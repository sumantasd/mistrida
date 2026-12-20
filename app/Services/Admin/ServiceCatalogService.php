<?php

namespace App\Services\Admin;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\ServiceCategory;
use App\Models\ServiceFaq;
use App\Models\ServicePricingHistory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServiceCatalogService
{
    private const ALLOWED_IMAGE_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    private const ALLOWED_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function authorize(User $actor, string $permission): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || ! $actor->can($permission)
        ) {
            throw new AuthorizationException("Missing required permission [{$permission}].");
        }
    }

    // -------------------------------------------------------------------------
    // Categories & Subcategories
    // -------------------------------------------------------------------------

    public function paginateCategories(
        User $actor,
        bool $subcategoriesOnly = false,
        string $search = '',
        string $statusFilter = '',
        ?int $parentId = null,
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorize($actor, 'service_categories.manage');

        return ServiceCategory::query()
            ->with(['parent:id,name'])
            ->withCount([
                'children',
                'services',
                'services as active_services_count' => fn ($q) => $q->where('is_active', true),
                'subcategoryServices',
                'mistriProfiles',
                'skills',
            ])
            ->when($subcategoriesOnly, fn ($q) => $q->whereNotNull('parent_id'), fn ($q) => $q->whereNull('parent_id'))
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($parentId !== null && $parentId > 0, fn ($q) => $q->where('parent_id', $parentId))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * Count verified, active, available Mistris with matching category/skill association and an active service area.
     */
    public function countEligibleMistrisForCategory(
        ServiceCategory $category,
        ?string $cityFilter = null,
        ?int $serviceAreaId = null,
        ?int $cityId = null,
        bool $enforceLocation = false,
    ): int {
        $hasLocationFilter = ($serviceAreaId !== null && $serviceAreaId > 0)
            || ($cityId !== null && $cityId > 0)
            || ($cityFilter !== null && trim($cityFilter) !== '');

        if ($enforceLocation && ! $hasLocationFilter) {
            return 0;
        }

        $categoryIds = ServiceCategory::query()
            ->where('id', $category->id)
            ->orWhere('parent_id', $category->id)
            ->pluck('id');

        return MistriProfile::query()
            ->where('verification_status', MistriVerificationStatus::Verified->value)
            ->where('is_available', true)
            ->whereHas('user', fn ($u) => $u->where('status', UserStatus::Active->value))
            ->whereHas('serviceAreas', function ($sa) use ($cityFilter, $serviceAreaId, $cityId): void {
                $sa->where('service_areas.is_active', true)
                    ->when($serviceAreaId !== null && $serviceAreaId > 0, fn ($q) => $q->where('service_areas.id', $serviceAreaId))
                    ->whereHas('city', function ($c) use ($cityFilter, $cityId): void {
                        $c->where('cities.is_active', true);
                        if ($cityId !== null && $cityId > 0) {
                            $c->where('cities.id', $cityId);
                        } elseif ($cityFilter !== null && trim($cityFilter) !== '') {
                            $cityName = trim(explode(',', $cityFilter)[0]);
                            $c->whereRaw('LOWER(cities.name) = ?', [strtolower($cityName)]);
                        }
                    });
            })
            ->where(function ($assoc) use ($categoryIds): void {
                $assoc->whereHas('categories', fn ($c) => $c
                    ->whereIn('service_categories.id', $categoryIds)
                    ->where('mistri_categories.is_active', true))
                    ->orWhereHas('skills', fn ($s) => $s
                        ->where('skills.is_active', true)
                        ->whereIn('skills.service_category_id', $categoryIds));
            })
            ->count();
    }

    /**
     * Explain why a category is hidden from the public Homepage (empty array = eligible & visible).
     *
     * @return list<string>
     */
    public function categoryUnavailabilityReasons(ServiceCategory $category, ?int $eligibleMistriCount = null, ?int $activeServiceCount = null): array
    {
        $reasons = [];

        if (! $category->is_active) {
            $reasons[] = 'Category is inactive';
        }

        $servicesCount = $activeServiceCount ?? $category->services()->where('is_active', true)->count();
        if ($servicesCount === 0) {
            $reasons[] = 'No active bookable service';
        }

        $mistriCount = $eligibleMistriCount ?? $this->countEligibleMistrisForCategory($category);
        if ($mistriCount === 0) {
            $reasons[] = 'No verified active Mistri with matching skill & active service area';
        }

        return $reasons;
    }

    /**
     * @param  array{name: string, slug?: ?string, parent_id?: int|string|null, description?: ?string, sort_order?: int|string, is_active?: bool}  $data
     */
    public function saveCategory(User $actor, ?int $categoryId, array $data, ?UploadedFile $image = null): ServiceCategory
    {
        $this->authorize($actor, 'service_categories.manage');

        $name = trim((string) $data['name']);
        $slug = isset($data['slug']) && trim((string) $data['slug']) !== ''
            ? Str::slug((string) $data['slug'])
            : Str::slug($name);

        if ($slug === '') {
            throw ValidationException::withMessages(['name' => 'Valid category name or slug is required.']);
        }

        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' && $data['parent_id'] !== null
            ? (int) $data['parent_id']
            : null;

        if ($categoryId !== null && $parentId !== null) {
            $this->guardNoCircularParent($categoryId, $parentId);
        }

        if ($parentId !== null) {
            $parent = ServiceCategory::query()->findOrFail($parentId);
            if ($parent->parent_id !== null) {
                throw ValidationException::withMessages(['parent_id' => 'Subcategories can only belong to a top-level parent category.']);
            }
        }

        $storedImagePath = $image !== null ? $this->storeCatalogImage($image, $parentId !== null ? 'subcategories' : 'categories') : null;

        return DB::transaction(function () use ($actor, $categoryId, $data, $name, $slug, $parentId, $storedImagePath): ServiceCategory {
            $duplicate = ServiceCategory::query()
                ->where('slug', $slug)
                ->when($categoryId !== null, fn ($q) => $q->where('id', '!=', $categoryId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['slug' => 'This category slug is already in use.']);
            }

            if ($categoryId === null) {
                $category = ServiceCategory::create([
                    'parent_id' => $parentId,
                    'name' => $name,
                    'slug' => $slug,
                    'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                    'icon_path' => $storedImagePath,
                    'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->activityLogger->log(
                    action: $parentId ? 'service_subcategory.created' : 'service_category.created',
                    summary: "Created category [{$category->name}]",
                    actor: $actor,
                    subject: $category,
                    newValues: ['name' => $category->name, 'is_active' => $category->is_active],
                );

                return $category;
            }

            $category = ServiceCategory::query()->lockForUpdate()->findOrFail($categoryId);
            $oldName = $category->name;
            $oldIconPath = $category->icon_path;

            $updates = [
                'parent_id' => $parentId,
                'name' => $name,
                'slug' => $slug,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];

            if ($storedImagePath !== null) {
                $updates['icon_path'] = $storedImagePath;
            } elseif (! empty($data['remove_image'])) {
                $updates['icon_path'] = null;
            }

            $category->forceFill($updates)->save();

            if ($oldIconPath && array_key_exists('icon_path', $updates) && $updates['icon_path'] !== $oldIconPath) {
                DB::afterCommit(static function () use ($oldIconPath): void {
                    app(\App\Services\Media\MediaStorageService::class)->deleteIfUnreferenced($oldIconPath);
                });
            }

            $this->activityLogger->log(
                action: $parentId ? 'service_subcategory.updated' : 'service_category.updated',
                summary: "Updated category [{$category->name}]",
                actor: $actor,
                subject: $category,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $category->name, 'is_active' => $category->is_active],
            );

            return $category;
        });
    }

    public function deleteCategory(User $actor, int $categoryId): void
    {
        $this->authorize($actor, 'service_categories.manage');

        DB::transaction(function () use ($actor, $categoryId): void {
            $category = ServiceCategory::query()
                ->withCount(['children', 'services', 'subcategoryServices', 'skills', 'mistriProfiles'])
                ->lockForUpdate()
                ->findOrFail($categoryId);

            if (
                $category->children_count > 0
                || $category->services_count > 0
                || $category->subcategory_services_count > 0
                || $category->skills_count > 0
                || $category->mistri_profiles_count > 0
            ) {
                throw ValidationException::withMessages([
                    'category' => 'Cannot delete a category that has subcategories, services, skills, or assigned Mistris. Deactivate it instead.',
                ]);
            }

            $name = $category->name;
            $category->delete();

            $this->activityLogger->log(
                action: 'service_category.deleted',
                summary: "Deleted category [{$name}]",
                actor: $actor,
                oldValues: ['name' => $name],
            );
        });
    }

    // -------------------------------------------------------------------------
    // Services
    // -------------------------------------------------------------------------

    public function paginateServices(
        User $actor,
        string $search = '',
        string $statusFilter = '',
        ?int $categoryId = null,
        string $featuredFilter = '',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorize($actor, 'services.manage');

        return Service::query()
            ->with(['category:id,name', 'subcategory:id,name'])
            ->withCount(['addons', 'faqs'])
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%')->orWhere('slug', 'like', '%'.trim($search).'%'))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($categoryId !== null && $categoryId > 0, fn ($q) => $q->where('category_id', $categoryId))
            ->when($featuredFilter === 'featured', fn ($q) => $q->where('is_featured', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $galleryFiles
     */
    public function saveService(
        User $actor,
        ?int $serviceId,
        array $data,
        ?UploadedFile $image = null,
        array $galleryFiles = [],
    ): Service {
        $this->authorize($actor, 'services.manage');

        $name = trim((string) $data['name']);
        $slug = isset($data['slug']) && trim((string) $data['slug']) !== ''
            ? Str::slug((string) $data['slug'])
            : Str::slug($name);

        if ($slug === '') {
            throw ValidationException::withMessages(['name' => 'Valid service name or slug is required.']);
        }

        $categoryId = (int) $data['category_id'];
        $subcategoryId = isset($data['subcategory_id']) && $data['subcategory_id'] !== '' && $data['subcategory_id'] !== null
            ? (int) $data['subcategory_id']
            : null;

        $category = ServiceCategory::query()->findOrFail($categoryId);
        if (! $category->is_active && ($serviceId === null || (int) Service::query()->whereKey($serviceId)->value('category_id') !== $categoryId)) {
            throw ValidationException::withMessages(['category_id' => 'Inactive categories cannot be newly selected for services.']);
        }

        if ($subcategoryId !== null) {
            $sub = ServiceCategory::query()->findOrFail($subcategoryId);
            if ($sub->parent_id !== $categoryId) {
                throw ValidationException::withMessages(['subcategory_id' => 'Selected subcategory does not belong to the chosen category.']);
            }
            if (! $sub->is_active && ($serviceId === null || (int) Service::query()->whereKey($serviceId)->value('subcategory_id') !== $subcategoryId)) {
                throw ValidationException::withMessages(['subcategory_id' => 'Inactive subcategories cannot be newly selected.']);
            }
        }

        $this->validatePricingPayload($data);

        $imagePath = $image !== null ? $this->storeCatalogImage($image, 'services') : null;
        $newGalleryPaths = [];
        foreach ($galleryFiles as $gFile) {
            if ($gFile instanceof UploadedFile) {
                $newGalleryPaths[] = $this->storeCatalogImage($gFile, 'services/gallery');
            }
        }

        return DB::transaction(function () use ($actor, $serviceId, $data, $name, $slug, $categoryId, $subcategoryId, $imagePath, $newGalleryPaths): Service {
            $duplicate = Service::query()
                ->where('slug', $slug)
                ->when($serviceId !== null, fn ($q) => $q->where('id', '!=', $serviceId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['slug' => 'This service slug is already in use.']);
            }

            if (! empty($data['is_featured'])) {
            $featuredCount = Service::query()
                ->where('is_featured', true)
                ->when($serviceId !== null, fn ($q) => $q->where('id', '!=', $serviceId))
                ->count();

            if ($featuredCount >= 6) {
                throw ValidationException::withMessages([
                    'is_featured' => 'Maximum 6 Featured Services can be selected for the homepage. Please unfeature an existing service first.',
                ]);
            }
        }

        $pricingType = (string) ($data['pricing_type'] ?? 'fixed');
            $basePrice = round((float) ($data['base_price'] ?? 0), 2);
            $minPrice = isset($data['min_price']) && $data['min_price'] !== '' ? round((float) $data['min_price'], 2) : null;
            $maxPrice = isset($data['max_price']) && $data['max_price'] !== '' ? round((float) $data['max_price'], 2) : null;
            $inspectionFee = round((float) ($data['inspection_fee'] ?? 0), 2);

            if ($serviceId === null) {
                $service = Service::create([
                    'category_id' => $categoryId,
                    'subcategory_id' => $subcategoryId,
                    'name' => $name,
                    'slug' => $slug,
                    'short_description' => isset($data['short_description']) && trim((string) $data['short_description']) !== '' ? trim((string) $data['short_description']) : null,
                    'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                    'pricing_type' => $pricingType,
                    'base_price' => $basePrice,
                    'min_price' => $minPrice,
                    'max_price' => $maxPrice,
                    'inspection_fee' => $inspectionFee,
                    'estimated_duration_mins' => isset($data['estimated_duration_mins']) && $data['estimated_duration_mins'] !== '' ? (int) $data['estimated_duration_mins'] : null,
                    'warranty_days' => max(0, (int) ($data['warranty_days'] ?? 0)),
                    'image_path' => $imagePath,
                    'gallery_paths' => $newGalleryPaths !== [] ? $newGalleryPaths : null,
                    'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                    'is_featured' => (bool) ($data['is_featured'] ?? false),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                ServicePricingHistory::create([
                    'service_id' => $service->id,
                    'changed_by' => $actor->id,
                    'new_pricing_type' => $pricingType,
                    'new_base_price' => $basePrice,
                    'new_min_price' => $minPrice,
                    'new_max_price' => $maxPrice,
                    'new_inspection_fee' => $inspectionFee,
                    'is_active' => true,
                    'notes' => 'Initial service pricing',
                    'created_at' => now(),
                ]);

                $this->activityLogger->log(
                    action: 'service.created',
                    summary: "Created service [{$service->name}]",
                    actor: $actor,
                    subject: $service,
                    newValues: ['name' => $service->name, 'is_active' => $service->is_active],
                );

                return $service;
            }

            $service = Service::query()->lockForUpdate()->findOrFail($serviceId);
            $oldName = $service->name;
            $oldImagePath = $service->image_path;
            $existingGallery = is_array($service->gallery_paths) ? $service->gallery_paths : [];
            $newImagePath = $imagePath ?? (! empty($data['remove_image']) ? null : $service->image_path);

            $service->forceFill([
                'category_id' => $categoryId,
                'subcategory_id' => $subcategoryId,
                'name' => $name,
                'slug' => $slug,
                'short_description' => isset($data['short_description']) && trim((string) $data['short_description']) !== '' ? trim((string) $data['short_description']) : null,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'estimated_duration_mins' => isset($data['estimated_duration_mins']) && $data['estimated_duration_mins'] !== '' ? (int) $data['estimated_duration_mins'] : null,
                'warranty_days' => max(0, (int) ($data['warranty_days'] ?? 0)),
                'image_path' => $newImagePath,
                'gallery_paths' => $newGalleryPaths !== [] ? array_values(array_merge($existingGallery, $newGalleryPaths)) : $service->gallery_paths,
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            if ($oldImagePath && $newImagePath !== $oldImagePath) {
                DB::afterCommit(static function () use ($oldImagePath): void {
                    app(\App\Services\Media\MediaStorageService::class)->deleteIfUnreferenced($oldImagePath);
                });
            }

            $this->activityLogger->log(
                action: 'service.updated',
                summary: "Updated service [{$service->name}]",
                actor: $actor,
                subject: $service,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $service->name, 'is_active' => $service->is_active],
            );

            return $service;
        });
    }

    // -------------------------------------------------------------------------
    // Service Pricing
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateServicePricing(User $actor, int $serviceId, array $data): Service
    {
        $this->authorize($actor, 'service_pricing.manage');
        $this->validatePricingPayload($data);

        return DB::transaction(function () use ($actor, $serviceId, $data): Service {
            $service = Service::query()->lockForUpdate()->findOrFail($serviceId);

            $oldType = $service->pricing_type;
            $oldBase = $service->base_price;
            $oldMin = $service->min_price;
            $oldMax = $service->max_price;
            $oldInsp = $service->inspection_fee;

            $newType = (string) $data['pricing_type'];
            $newBase = round((float) $data['base_price'], 2);
            $newMin = isset($data['min_price']) && $data['min_price'] !== '' ? round((float) $data['min_price'], 2) : null;
            $newMax = isset($data['max_price']) && $data['max_price'] !== '' ? round((float) $data['max_price'], 2) : null;
            $newInsp = round((float) ($data['inspection_fee'] ?? 0), 2);
            $isActive = (bool) ($data['is_active'] ?? true);

            $service->forceFill([
                'pricing_type' => $newType,
                'base_price' => $newBase,
                'min_price' => $newMin,
                'max_price' => $newMax,
                'inspection_fee' => $newInsp,
            ])->save();

            ServicePricingHistory::create([
                'service_id' => $service->id,
                'changed_by' => $actor->id,
                'old_pricing_type' => $oldType,
                'new_pricing_type' => $newType,
                'old_base_price' => $oldBase,
                'new_base_price' => $newBase,
                'old_min_price' => $oldMin,
                'new_min_price' => $newMin,
                'old_max_price' => $oldMax,
                'new_max_price' => $newMax,
                'old_inspection_fee' => $oldInsp,
                'new_inspection_fee' => $newInsp,
                'is_active' => $isActive,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? Str::limit(trim((string) $data['notes']), 255, '') : null,
                'created_at' => now(),
            ]);

            $this->activityLogger->log(
                action: 'service_pricing.updated',
                summary: "Updated pricing for [{$service->name}] (INR {$newBase})",
                actor: $actor,
                subject: $service,
                oldValues: ['notes' => "{$oldType} INR {$oldBase}"],
                newValues: ['notes' => "{$newType} INR {$newBase}"],
            );

            return $service->refresh();
        });
    }

    // -------------------------------------------------------------------------
    // Service Add-ons
    // -------------------------------------------------------------------------

    public function paginateAddons(User $actor, string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        $this->authorize($actor, 'services.manage');

        return ServiceAddon::query()
            ->withCount('services')
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array{name: string, description?: ?string, price: float|int|string, is_active?: bool}  $data
     */
    public function saveAddon(User $actor, ?int $addonId, array $data): ServiceAddon
    {
        $this->authorize($actor, 'services.manage');

        $name = trim((string) $data['name']);
        $slug = Str::slug($name);
        $price = round((float) $data['price'], 2);

        if ($price < 0) {
            throw ValidationException::withMessages(['price' => 'Add-on price cannot be negative.']);
        }

        return DB::transaction(function () use ($actor, $addonId, $data, $name, $slug, $price): ServiceAddon {
            $duplicate = ServiceAddon::query()
                ->where('slug', $slug)
                ->when($addonId !== null, fn ($q) => $q->where('id', '!=', $addonId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name' => 'An add-on with this name already exists.']);
            }

            if ($addonId === null) {
                $addon = ServiceAddon::create([
                    'name' => $name,
                    'slug' => $slug,
                    'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                    'price' => $price,
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->activityLogger->log(
                    action: 'service_addon.created',
                    summary: "Created add-on [{$addon->name}]",
                    actor: $actor,
                    subject: $addon,
                    newValues: ['name' => $addon->name, 'is_active' => $addon->is_active],
                );

                return $addon;
            }

            $addon = ServiceAddon::query()->lockForUpdate()->findOrFail($addonId);
            $addon->forceFill([
                'name' => $name,
                'slug' => $slug,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'price' => $price,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            $this->activityLogger->log(
                action: 'service_addon.updated',
                summary: "Updated add-on [{$addon->name}]",
                actor: $actor,
                subject: $addon,
                newValues: ['name' => $addon->name, 'is_active' => $addon->is_active],
            );

            return $addon;
        });
    }

    /**
     * @param  list<int|string>  $addonIds
     */
    public function syncServiceAddons(User $actor, int $serviceId, array $addonIds): Service
    {
        $this->authorize($actor, 'services.manage');

        $ids = array_values(array_unique(array_map('intval', $addonIds)));

        return DB::transaction(function () use ($actor, $serviceId, $ids): Service {
            $service = Service::query()->lockForUpdate()->findOrFail($serviceId);
            $syncData = [];
            foreach ($ids as $id) {
                $syncData[$id] = ['is_active' => true];
            }
            $service->addons()->sync($syncData);

            $this->activityLogger->log(
                action: 'service.addons_updated',
                summary: "Updated add-ons for service [{$service->name}]",
                actor: $actor,
                subject: $service,
                newValues: ['notes' => 'Add-ons count: '.count($ids)],
            );

            return $service->refresh()->load('addons');
        });
    }

    public function deleteAddon(User $actor, int $addonId): void
    {
        $this->authorize($actor, 'services.manage');

        DB::transaction(function () use ($actor, $addonId): void {
            $addon = ServiceAddon::query()->withCount('services')->lockForUpdate()->findOrFail($addonId);
            if ($addon->services_count > 0) {
                throw ValidationException::withMessages([
                    'addon' => 'Cannot delete an add-on that is assigned to services. Detach or deactivate it first.',
                ]);
            }

            $name = $addon->name;
            $addon->delete();

            $this->activityLogger->log(
                action: 'service_addon.deleted',
                summary: "Deleted add-on [{$name}]",
                actor: $actor,
                oldValues: ['name' => $name],
            );
        });
    }

    // -------------------------------------------------------------------------
    // Service FAQs
    // -------------------------------------------------------------------------

    public function paginateFaqs(User $actor, string $search = '', ?int $categoryId = null, ?int $serviceId = null, int $perPage = 10): LengthAwarePaginator
    {
        $this->authorize($actor, 'services.manage');

        return ServiceFaq::query()
            ->with(['category:id,name', 'service:id,name'])
            ->when(trim($search) !== '', fn ($q) => $q->where('question', 'like', '%'.trim($search).'%'))
            ->when($categoryId !== null && $categoryId > 0, fn ($q) => $q->where('service_category_id', $categoryId))
            ->when($serviceId !== null && $serviceId > 0, fn ($q) => $q->where('service_id', $serviceId))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * @param  array{service_category_id?: int|string|null, service_id?: int|string|null, question: string, answer: string, sort_order?: int|string, is_active?: bool}  $data
     */
    public function saveFaq(User $actor, ?int $faqId, array $data): ServiceFaq
    {
        $this->authorize($actor, 'services.manage');

        $catId = isset($data['service_category_id']) && $data['service_category_id'] !== '' ? (int) $data['service_category_id'] : null;
        $srvId = isset($data['service_id']) && $data['service_id'] !== '' ? (int) $data['service_id'] : null;

        if ($catId === null && $srvId === null) {
            throw ValidationException::withMessages(['service_category_id' => 'Assign the FAQ to a category or a service.']);
        }

        return DB::transaction(function () use ($actor, $faqId, $data, $catId, $srvId): ServiceFaq {
            if ($faqId === null) {
                $faq = ServiceFaq::create([
                    'service_category_id' => $catId,
                    'service_id' => $srvId,
                    'question' => trim((string) $data['question']),
                    'answer' => trim((string) $data['answer']),
                    'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->activityLogger->log(
                    action: 'service_faq.created',
                    summary: "Created FAQ #{$faq->id}",
                    actor: $actor,
                    subject: $faq,
                );

                return $faq;
            }

            $faq = ServiceFaq::query()->lockForUpdate()->findOrFail($faqId);
            $faq->forceFill([
                'service_category_id' => $catId,
                'service_id' => $srvId,
                'question' => trim((string) $data['question']),
                'answer' => trim((string) $data['answer']),
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            $this->activityLogger->log(
                action: 'service_faq.updated',
                summary: "Updated FAQ #{$faq->id}",
                actor: $actor,
                subject: $faq,
            );

            return $faq;
        });
    }

    public function deleteFaq(User $actor, int $faqId): void
    {
        $this->authorize($actor, 'services.manage');
        $faq = ServiceFaq::query()->findOrFail($faqId);
        $faq->delete();

        $this->activityLogger->log(
            action: 'service_faq.deleted',
            summary: "Deleted FAQ #{$faqId}",
            actor: $actor,
        );
    }

    // -------------------------------------------------------------------------
    // Public / Customer-Facing Active Catalog Queries
    // -------------------------------------------------------------------------

    /**
     * Public / Homepage eligible categories enforcing ALL 6 visibility rules:
     * 1. Category is active
     * 2. At least one suitable Mistri is verified
     * 3. Mistri account is active and eligible to receive bookings (is_available = true)
     * 4. Mistri has required skill/category association
     * 5. Mistri serves an active service area (matching customer city if selected)
     * 6. Relevant bookable service is active and available
     *
     * @return Collection<int, ServiceCategory>
     */
    public function eligibleHomepageCategories(
        ?string $cityFilter = null,
        ?int $serviceAreaId = null,
        ?int $cityId = null,
        bool $enforceLocation = false,
    ): Collection {
        $hasLocationFilter = ($serviceAreaId !== null && $serviceAreaId > 0)
            || ($cityId !== null && $cityId > 0)
            || ($cityFilter !== null && trim($cityFilter) !== '');

        if ($enforceLocation && ! $hasLocationFilter) {
            return collect();
        }

        $applyEligibleMistriFilter = function ($m) use ($cityFilter, $serviceAreaId, $cityId): void {
            $m->where('mistri_profiles.verification_status', MistriVerificationStatus::Verified->value)
                ->where('mistri_profiles.is_available', true)
                ->whereHas('user', fn ($u) => $u->where('status', UserStatus::Active->value))
                ->whereHas('serviceAreas', function ($sa) use ($cityFilter, $serviceAreaId, $cityId): void {
                    $sa->where('service_areas.is_active', true)
                        ->when($serviceAreaId !== null && $serviceAreaId > 0, fn ($q) => $q->where('service_areas.id', $serviceAreaId))
                        ->whereHas('city', function ($c) use ($cityFilter, $cityId): void {
                            $c->where('cities.is_active', true);
                            if ($cityId !== null && $cityId > 0) {
                                $c->where('cities.id', $cityId);
                            } elseif ($cityFilter !== null && trim($cityFilter) !== '') {
                                $cityName = trim(explode(',', $cityFilter)[0]);
                                $c->whereRaw('LOWER(cities.name) = ?', [strtolower($cityName)]);
                            }
                        });
                });
        };

        return ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->whereHas('services', function ($s): void {
                $s->where('is_active', true)
                    ->where(fn ($sub) => $sub->whereNull('subcategory_id')
                        ->orWhereHas('subcategory', fn ($sc) => $sc->where('is_active', true)));
            })
            ->where(function ($eligibility) use ($applyEligibleMistriFilter): void {
                $eligibility
                    ->whereHas('mistriProfiles', function ($m) use ($applyEligibleMistriFilter): void {
                        $m->where('mistri_categories.is_active', true);
                        $applyEligibleMistriFilter($m);
                    })
                    ->orWhereHas('children', function ($child) use ($applyEligibleMistriFilter): void {
                        $child->where('is_active', true)
                            ->whereHas('mistriProfiles', function ($m) use ($applyEligibleMistriFilter): void {
                                $m->where('mistri_categories.is_active', true);
                                $applyEligibleMistriFilter($m);
                            });
                    })
                    ->orWhereHas('skills', function ($skill) use ($applyEligibleMistriFilter): void {
                        $skill->where('is_active', true)
                            ->whereHas('mistriProfiles', $applyEligibleMistriFilter);
                    })
                    ->orWhereHas('children.skills', function ($skill) use ($applyEligibleMistriFilter): void {
                        $skill->where('is_active', true)
                            ->whereHas('mistriProfiles', $applyEligibleMistriFilter);
                    });
            })
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, ServiceCategory>
     */
    public function publicActiveCategories(): Collection
    {
        return ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function publicActiveServices(?int $categoryId = null, string $search = '', int $perPage = 15, ?int $subcategoryId = null): LengthAwarePaginator
    {
        return Service::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->when($subcategoryId !== null && $subcategoryId > 0, fn ($q) => $q->where('subcategory_id', $subcategoryId))
            ->with(['category:id,name,slug', 'subcategory:id,name,slug'])
            ->when($categoryId !== null && $categoryId > 0, fn ($q) => $q->where('category_id', $categoryId))
            ->when(trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function publicServiceBySlug(string $slug): Service
    {
        return Service::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with([
                'category:id,name,slug',
                'subcategory:id,name,slug',
                'addons' => fn ($q) => $q->where('service_addons.is_active', true),
                'faqs' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
            ])
            ->firstOrFail();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function guardNoCircularParent(int $categoryId, int $parentId): void
    {
        if ($categoryId === $parentId) {
            throw ValidationException::withMessages(['parent_id' => 'A category cannot be its own parent.']);
        }

        $cursor = ServiceCategory::query()->find($parentId);
        $visited = [$categoryId];

        while ($cursor !== null) {
            if (in_array($cursor->id, $visited, true)) {
                throw ValidationException::withMessages(['parent_id' => 'Circular parent-child relationship is not allowed.']);
            }
            $visited[] = $cursor->id;
            $cursor = $cursor->parent_id ? ServiceCategory::query()->find($cursor->parent_id) : null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validatePricingPayload(array $data): void
    {
        $type = (string) ($data['pricing_type'] ?? 'fixed');
        if (! in_array($type, Service::PRICING_TYPES, true)) {
            throw ValidationException::withMessages(['pricing_type' => 'Invalid pricing type.']);
        }

        $base = (float) ($data['base_price'] ?? 0);
        $insp = (float) ($data['inspection_fee'] ?? 0);
        $min = isset($data['min_price']) && $data['min_price'] !== '' ? (float) $data['min_price'] : null;
        $max = isset($data['max_price']) && $data['max_price'] !== '' ? (float) $data['max_price'] : null;

        if ($base < 0 || $insp < 0 || ($min !== null && $min < 0) || ($max !== null && $max < 0)) {
            throw ValidationException::withMessages(['base_price' => 'Prices and fees cannot be negative.']);
        }

        if ($min !== null && $max !== null && $min > $max) {
            throw ValidationException::withMessages(['max_price' => 'Maximum price must be greater than or equal to minimum price.']);
        }
    }

    private function storeCatalogImage(UploadedFile $file, string $subDir): string
    {
        $profile = match ($subDir) {
            'categories' => 'category',
            'subcategories' => 'subcategory',
            default => 'service',
        };

        return app(\App\Services\Media\MediaStorageService::class)
            ->storeOptimizedImage($file, $profile)['path'];
    }
}
