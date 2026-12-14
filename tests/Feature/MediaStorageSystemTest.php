<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\Review;
use App\Models\ReviewImage;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\KycManagementService;
use App\Services\Admin\ReviewManagementService;
use App\Services\Admin\ServiceCatalogService;
use App\Services\Media\MediaStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MediaStorageSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        foreach (['services.manage', 'mistris.verify'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        foreach (['admin', 'customer', 'mistri'] as $role) {
            $r = Role::findOrCreate($role, 'web');
            if ($role === 'admin') {
                $r->givePermissionTo(['services.manage', 'mistris.verify']);
            }
        }
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create([
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function makeLargeJpgUpload(string $filename = 'photo.jpg', int $width = 2400, int $height = 1800): UploadedFile
    {
        $img = imagecreatetruecolor($width, $height);
        // Paint varied noise/blocks so raw JPEG is reasonably large and compressible
        for ($y = 0; $y < $height; $y += 40) {
            for ($x = 0; $x < $width; $x += 40) {
                $color = imagecolorallocate($img, ($x * 3) % 255, ($y * 5) % 255, (($x + $y) * 7) % 255);
                imagefilledrectangle($img, $x, $y, $x + 39, $y + 39, $color);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'mistrida_test_');
        $jpgPath = $tmp.'.jpg';
        @unlink($tmp);
        imagejpeg($img, $jpgPath, 95);
        imagedestroy($img);

        return new UploadedFile($jpgPath, $filename, 'image/jpeg', null, true);
    }

    public function test_service_image_upload_compresses_resizes_to_webp_and_never_uses_localhost_url(): void
    {
        $admin = $this->makeUser('admin');
        $category = ServiceCategory::create([
            'name' => 'Electrical Service',
            'slug' => 'electrical-service',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $upload = $this->makeLargeJpgUpload('big-service.jpg', 2400, 1800);
        $rawSize = filesize($upload->getRealPath());

        /** @var ServiceCatalogService $catalog */
        $catalog = app(ServiceCatalogService::class);
        $service = $catalog->saveService($admin, null, [
            'category_id' => $category->id,
            'name' => 'Switchboard Installation',
            'slug' => 'switchboard-installation',
            'pricing_type' => 'fixed',
            'base_price' => 499,
            'is_active' => true,
        ], $upload);

        $this->assertNotNull($service->image_path);
        $this->assertStringStartsWith('services/', $service->image_path);
        $this->assertStringEndsWith('.webp', $service->image_path);
        $this->assertStringNotContainsString('http://', $service->image_path);
        $this->assertStringNotContainsString('localhost', $service->image_path);

        Storage::disk('public')->assertExists($service->image_path);
        $optimizedBinary = Storage::disk('public')->get($service->image_path);
        $this->assertLessThan($rawSize, strlen($optimizedBinary));

        [$w, $h] = getimagesizefromstring($optimizedBinary);
        $this->assertLessThanOrEqual(1200, $w);
        $this->assertLessThanOrEqual(1200, $h);
        $this->assertEqualsWithDelta(4 / 3, $w / $h, 0.02);

        $url = $service->imageUrl();
        $this->assertStringNotContainsString('http://localhost', $url);
        $this->assertStringContainsString($service->image_path, $url);
    }

    public function test_replacing_or_deleting_image_only_deletes_unreferenced_files(): void
    {
        $admin = $this->makeUser('admin');
        $category = ServiceCategory::create([
            'name' => 'Plumbing Service',
            'slug' => 'plumbing-service',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $firstUpload = $this->makeLargeJpgUpload('first.jpg', 1200, 900);
        $secondUpload = $this->makeLargeJpgUpload('second.jpg', 1200, 900);

        /** @var ServiceCatalogService $catalog */
        $catalog = app(ServiceCatalogService::class);
        $serviceA = $catalog->saveService($admin, null, [
            'category_id' => $category->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ], $firstUpload);

        $sharedPath = $serviceA->image_path;

        // Another service references the same path
        Service::create([
            'category_id' => $category->id,
            'name' => 'Mixer Repair',
            'slug' => 'mixer-repair',
            'pricing_type' => 'fixed',
            'base_price' => 399,
            'image_path' => $sharedPath,
            'is_active' => true,
        ]);

        // Replace serviceA image: sharedPath must STILL exist because Mixer Repair references it
        $catalog->saveService($admin, $serviceA->id, [
            'category_id' => $category->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ], $secondUpload);

        Storage::disk('public')->assertExists($sharedPath);
        $serviceA->refresh();
        $secondPath = $serviceA->image_path;
        $this->assertNotSame($sharedPath, $secondPath);
        Storage::disk('public')->assertExists($secondPath);

        // Now remove image from serviceA (no other references to $secondPath) -> must delete $secondPath
        $catalog->saveService($admin, $serviceA->id, [
            'category_id' => $category->id,
            'name' => 'Tap Repair',
            'slug' => 'tap-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'remove_image' => true,
            'is_active' => true,
        ]);

        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_missing_file_fallback_and_legacy_static_images_work_gracefully(): void
    {
        $category = ServiceCategory::create([
            'name' => 'AC Service',
            'slug' => 'ac-service',
            'icon_path' => 'images/mistri-da-icon.png',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->assertStringContainsString('images/mistri-da-icon.png', (string) $category->imageUrl());

        $serviceWithMissingFile = Service::create([
            'category_id' => $category->id,
            'name' => 'AC Gas Refill',
            'slug' => 'ac-gas-refill',
            'pricing_type' => 'fixed',
            'base_price' => 1499,
            'image_path' => 'services/does-not-exist.webp',
            'is_active' => true,
        ]);

        // Missing file on disk should fall back cleanly instead of returning broken storage path
        $resolved = $serviceWithMissingFile->imageUrl();
        $this->assertStringNotContainsString('does-not-exist.webp', $resolved);
        $this->assertStringContainsString('images/', $resolved);
    }

    public function test_kyc_keeps_original_unchanged_and_creates_private_preview_for_admin_only(): void
    {
        $admin = $this->makeUser('admin');
        $mistri = $this->makeUser('mistri');
        $otherCustomer = $this->makeUser('customer');

        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MST-9001',
            'verification_status' => MistriVerificationStatus::Pending,
            'is_active' => true,
        ]);

        $upload = $this->makeLargeJpgUpload('aadhaar-front.jpg', 1600, 1200);
        $originalBytes = file_get_contents($upload->getRealPath());

        /** @var KycManagementService $kycService */
        $kycService = app(KycManagementService::class);
        $doc = $kycService->uploadDocument(
            $mistri,
            $profile->id,
            $upload,
            'aadhaar',
            '123456789012'
        );

        $this->assertSame('local', $doc->disk);
        $this->assertStringStartsWith("kyc/originals/{$profile->id}/", $doc->file_path);
        $this->assertNotNull($doc->preview_path);
        $this->assertStringStartsWith("kyc/previews/{$profile->id}/", $doc->preview_path);
        $this->assertStringEndsWith('.webp', $doc->preview_path);

        Storage::disk('local')->assertExists($doc->file_path);
        Storage::disk('local')->assertExists($doc->preview_path);
        Storage::disk('public')->assertMissing($doc->file_path);
        Storage::disk('public')->assertMissing($doc->preview_path);

        // Original is byte-for-byte identical
        $this->assertSame($originalBytes, Storage::disk('local')->get($doc->file_path));

        // Admin can view private preview and download original
        $this->actingAs($admin)
            ->get(route('admin.kyc.document', ['document' => $doc->id, 'preview' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($admin)
            ->get(route('admin.kyc.document', ['document' => $doc->id, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Unauthorized customer cannot access KYC endpoint
        $this->actingAs($otherCustomer)
            ->get(route('admin.kyc.document', ['document' => $doc->id, 'preview' => 1]))
            ->assertStatus(403);
    }

    public function test_customer_review_images_upload_compress_and_enforce_ownership_on_delete(): void
    {
        $customer = $this->makeUser('customer');
        $otherCustomer = $this->makeUser('customer');
        $mistri = $this->makeUser('mistri');

        $category = ServiceCategory::create([
            'name' => 'Cleaning',
            'slug' => 'cleaning',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Kitchen Deep Clean',
            'slug' => 'kitchen-deep-clean',
            'pricing_type' => 'fixed',
            'base_price' => 999,
            'is_active' => true,
        ]);

        $booking = Booking::create([
            'booking_number' => 'BK-REV-1001',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'address_snapshot' => '123 Test St',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 999,
            'estimated_total_snapshot' => 999,
            'request_expires_at' => now()->addHours(2),
            'problem_description' => 'Deep clean needed',
            'total_amount' => 999,
            'customer_name' => $customer->name,
            'customer_phone' => '9999999999',
        ]);

        $img1 = $this->makeLargeJpgUpload('clean-1.jpg', 1800, 1200);
        $img2 = $this->makeLargeJpgUpload('clean-2.jpg', 1500, 1000);

        /** @var ReviewManagementService $reviewService */
        $reviewService = app(ReviewManagementService::class);
        $review = $reviewService->submitCustomerReview($booking, $customer, [
            'rating' => 5,
            'comment' => 'Great work!',
        ], [$img1, $img2]);

        $this->assertCount(2, $review->images);
        foreach ($review->images as $reviewImage) {
            $this->assertStringStartsWith('reviews/', $reviewImage->image_path);
            $this->assertStringEndsWith('.webp', $reviewImage->image_path);
            Storage::disk('public')->assertExists($reviewImage->image_path);
            $this->assertStringNotContainsString('http://localhost', (string) $reviewImage->url());
        }

        // Another customer cannot delete review image
        $firstImage = $review->images->first();
        try {
            $reviewService->deleteReviewImage($firstImage, $otherCustomer);
            $this->fail('Expected 403 exception when non-owner tries to delete review image.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Owner can delete review image and file is removed
        $deletedPath = $firstImage->image_path;
        $reviewService->deleteReviewImage($firstImage, $customer);
        Storage::disk('public')->assertMissing($deletedPath);
        $this->assertDatabaseMissing('review_images', ['id' => $firstImage->id]);
    }

    public function test_review_rejects_more_than_four_images(): void
    {
        $customer = $this->makeUser('customer');
        $mistri = $this->makeUser('mistri');
        $category = ServiceCategory::create([
            'name' => 'Painting',
            'slug' => 'painting',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Wall Paint',
            'slug' => 'wall-paint',
            'pricing_type' => 'fixed',
            'base_price' => 1999,
            'is_active' => true,
        ]);
        $booking = Booking::create([
            'booking_number' => 'BK-REV-1002',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'address_snapshot' => '123 Test St',
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 1999,
            'estimated_total_snapshot' => 1999,
            'request_expires_at' => now()->addHours(2),
            'problem_description' => 'Wall paint needed',
            'total_amount' => 1999,
            'customer_name' => $customer->name,
            'customer_phone' => '9999999998',
        ]);

        $files = [
            $this->makeLargeJpgUpload('1.jpg', 800, 600),
            $this->makeLargeJpgUpload('2.jpg', 800, 600),
            $this->makeLargeJpgUpload('3.jpg', 800, 600),
            $this->makeLargeJpgUpload('4.jpg', 800, 600),
            $this->makeLargeJpgUpload('5.jpg', 800, 600),
        ];

        $this->expectException(ValidationException::class);
        app(ReviewManagementService::class)->submitCustomerReview($booking, $customer, [
            'rating' => 5,
            'comment' => 'Too many images',
        ], $files);
    }
}
