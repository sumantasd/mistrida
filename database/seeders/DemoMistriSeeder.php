<?php

namespace Database\Seeders;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;

class DemoMistriSeeder extends Seeder
{
    /**
     * Seed 28 idempotent TEST Demo Mistris (2 per official category), activate the
     * 14 categories + 55 subcategories, and ensure active services & service areas
     * for local/testing development ONLY.
     */
    public function run(): void
    {
        if (app()->environment('production') || ! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoMistriSeeder is strictly restricted to local and testing environments.');
        }

        DB::transaction(function (): void {
            Role::firstOrCreate(['name' => 'mistri', 'guard_name' => 'web']);
            Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

            // 1. Ensure official 14 categories, 55 subcategories, and 55 skills exist
            (new OfficialServiceCatalogueSeeder())->syncCatalogue(false);

            // 2. Activate all 14 official main categories and 55 subcategories in local/testing only
            $officialSlugs = collect(OfficialServiceCatalogueSeeder::definition())->pluck('slug')->all();
            $mainCategories = ServiceCategory::query()
                ->whereNull('parent_id')
                ->whereIn('slug', $officialSlugs)
                ->orderBy('sort_order')
                ->get();

            ServiceCategory::query()
                ->whereIn('id', $mainCategories->pluck('id'))
                ->update(['is_active' => true]);

            ServiceCategory::query()
                ->whereIn('parent_id', $mainCategories->pluck('id'))
                ->update(['is_active' => true]);

            // 3. Reuse an existing active city or create a default local test city + active service area
            $city = City::query()->where('is_active', true)->orderBy('id')->first();
            if ($city === null) {
                $city = City::create([
                    'name' => 'Kolkata',
                    'state' => 'West Bengal',
                    'slug' => 'kolkata',
                    'is_active' => true,
                ]);
            }

            $serviceArea = ServiceArea::query()
                ->where('city_id', $city->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if ($serviceArea === null) {
                $serviceArea = ServiceArea::create([
                    'city_id' => $city->id,
                    'name' => 'Salt Lake',
                    'pincode' => '700091',
                    'radius_km' => 15,
                    'is_active' => true,
                ]);
            }

            // 4. Ensure each of the 14 categories has at least one active bookable service
            //    and 2 verified, active, available Demo Mistris with matching skills & service area
            foreach ($mainCategories as $catIndex => $category) {
                $firstSubcategory = ServiceCategory::query()
                    ->where('parent_id', $category->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->first();

                $hasActiveService = Service::query()
                    ->where('category_id', $category->id)
                    ->where('is_active', true)
                    ->exists();

                if (! $hasActiveService) {
                    $serviceSlug = $category->slug.'-standard-visit';
                    $existingService = Service::withTrashed()->where('slug', $serviceSlug)->first();
                    if ($existingService !== null) {
                        if ($existingService->trashed()) {
                            $existingService->restore();
                        }
                        $existingService->forceFill([
                            'category_id' => $category->id,
                            'subcategory_id' => $firstSubcategory?->id,
                            'is_active' => true,
                        ])->save();
                    } else {
                        Service::create([
                            'category_id' => $category->id,
                            'subcategory_id' => $firstSubcategory?->id,
                            'name' => $firstSubcategory ? $firstSubcategory->name.' Service' : $category->name.' Standard',
                            'slug' => $serviceSlug,
                            'short_description' => $firstSubcategory?->description ?? $category->description,
                            'description' => $category->description,
                            'pricing_type' => 'fixed',
                            'base_price' => 399.00 + ($catIndex * 50),
                            'inspection_fee' => 99.00,
                            'estimated_duration_mins' => 60,
                            'warranty_days' => 30,
                            'sort_order' => $catIndex + 1,
                            'is_featured' => $catIndex < 4,
                            'is_active' => true,
                        ]);
                    }
                }

                $categorySkillIds = Skill::query()
                    ->where('service_category_id', $category->id)
                    ->where('is_active', true)
                    ->pluck('id')
                    ->all();

                $catNum = str_pad((string) ($catIndex + 1), 2, '0', STR_PAD_LEFT);

                for ($slot = 1; $slot <= 2; $slot++) {
                    $email = "demo.mistri.{$catNum}.{$slot}@test.mistrida.local";
                    $phone = '+9199999'.$catNum.'0'.$slot;
                    $providerCode = "DEMO-M{$catNum}-0{$slot}";

                    $user = User::withTrashed()->where('email', $email)->first();
                    if ($user === null) {
                        $user = User::create([
                            'name' => "Demo {$category->name} Mistri {$slot} (TEST)",
                            'email' => $email,
                            'phone' => $phone,
                            'password' => Hash::make(Str::random(32)),
                            'status' => UserStatus::Active,
                            'email_verified_at' => now(),
                            'phone_verified_at' => now(),
                        ]);
                    } else {
                        if ($user->trashed()) {
                            $user->restore();
                        }
                        $user->forceFill([
                            'status' => UserStatus::Active,
                            'email_verified_at' => $user->email_verified_at ?? now(),
                            'phone_verified_at' => $user->phone_verified_at ?? now(),
                        ])->save();
                    }

                    if (! $user->hasRole('mistri')) {
                        $user->assignRole('mistri');
                    }

                    $bio = match ($category->slug) {
                        'patient-care-attendant' => 'TEST demo non-medical home care attendant for elderly and recovery support (not a licensed medical doctor or nurse).',
                        'pest-control-service' => 'TEST demo safety-trained pest control technician following approved protective treatment protocols.',
                        default => "TEST demo verified service professional for {$category->name}.",
                    };

                    $profile = MistriProfile::withTrashed()->where('user_id', $user->id)->first();
                    if ($profile === null) {
                        $profile = MistriProfile::create([
                            'user_id' => $user->id,
                            'provider_code' => $providerCode,
                            'gender' => $slot === 1 ? 'male' : 'female',
                            'bio' => $bio,
                            'experience_years' => 3 + $slot,
                            'service_area_summary' => "{$city->name} ({$serviceArea->name})",
                            'verification_status' => MistriVerificationStatus::Verified->value,
                            'verified_at' => now(),
                            'is_available' => true,
                        ]);
                    } else {
                        if ($profile->trashed()) {
                            $profile->restore();
                        }
                        $profile->forceFill([
                            'gender' => $profile->gender ?: ($slot === 1 ? 'male' : 'female'),
                            'verification_status' => MistriVerificationStatus::Verified->value,
                            'verified_at' => $profile->verified_at ?? now(),
                            'is_available' => true,
                        ])->save();
                    }

                    $activeCategoryServices = Service::query()
                        ->where('category_id', $category->id)
                        ->where('is_active', true)
                        ->get();

                    foreach ($activeCategoryServices as $srv) {
                        $base = max(199, (float) ($srv->base_price ?: (399 + ($catIndex * 50))));
                        $mistriPrice = $slot === 1 ? $base : $base + 150;
                        MistriServicePrice::query()->firstOrCreate(
                            [
                                'mistri_profile_id' => $profile->id,
                                'service_id' => $srv->id,
                            ],
                            [
                                'price' => $mistriPrice,
                                'is_active' => true,
                            ]
                        );
                    }

                    $profile->categories()->syncWithoutDetaching([
                        $category->id => ['is_active' => true],
                    ]);

                    if (! empty($categorySkillIds)) {
                        $skillPivot = [];
                        foreach ($categorySkillIds as $skillId) {
                            $skillPivot[$skillId] = [
                                'proficiency_level' => 'expert',
                                'experience_years' => 3 + $slot,
                                'is_verified_claim' => true,
                            ];
                        }
                        $profile->skills()->syncWithoutDetaching($skillPivot);
                    }

                    $profile->serviceAreas()->syncWithoutDetaching([
                        $serviceArea->id => ['radius_km' => 15, 'is_primary' => true],
                    ]);
                }
            }
        });
    }
}
