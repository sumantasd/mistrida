<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CmsHomepageSection;
use App\Models\CmsMediaAsset;
use App\Models\CmsNavigationItem;
use App\Models\CmsPage;
use App\Models\ContactInquiry;
use App\Models\Review;
use App\Services\Admin\WebsiteCmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminWebsiteController extends Controller
{
    public function dashboard(WebsiteCmsService $cms): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Website CMS dashboard stats retrieved.',
            'data' => $cms->getDashboardStats(),
        ]);
    }

    public function pages(WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();

        return response()->json([
            'success' => true,
            'message' => 'CMS pages retrieved.',
            'data' => CmsPage::query()->with('author:id,name')->latest('id')->paginate(20),
        ]);
    }

    public function storePage(Request $request, WebsiteCmsService $cms): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200'],
            'content' => ['nullable', 'string'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'in:draft,published'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'CMS page created.',
            'data' => $cms->savePage($validated, $request->user()),
        ], 201);
    }

    public function updatePage(Request $request, int $pageId, WebsiteCmsService $cms): JsonResponse
    {
        $page = CmsPage::query()->findOrFail($pageId);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200'],
            'content' => ['nullable', 'string'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'in:draft,published'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'CMS page updated.',
            'data' => $cms->savePage($validated, $request->user(), $page),
        ]);
    }

    public function publishPage(Request $request, int $pageId, WebsiteCmsService $cms): JsonResponse
    {
        $page = CmsPage::query()->findOrFail($pageId);

        return response()->json([
            'success' => true,
            'message' => 'CMS page published.',
            'data' => $cms->publishPage($page, $request->user()),
        ]);
    }

    public function destroyPage(Request $request, int $pageId, WebsiteCmsService $cms): JsonResponse
    {
        $page = CmsPage::query()->findOrFail($pageId);
        $cms->deletePage($page, $request->user());

        return response()->json(['success' => true, 'message' => 'CMS page deleted.']);
    }

    public function homepageSections(WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();

        return response()->json([
            'success' => true,
            'message' => 'Homepage sections retrieved.',
            'data' => CmsHomepageSection::query()->orderBy('display_order')->get(),
        ]);
    }

    public function updateHomepageSection(Request $request, int $sectionId, WebsiteCmsService $cms): JsonResponse
    {
        $section = CmsHomepageSection::query()->findOrFail($sectionId);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:1000'],
            'badge_text' => ['nullable', 'string', 'max:120'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_url' => ['nullable', 'string', 'max:500'],
            'is_enabled' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'publish_now' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Homepage section updated.',
            'data' => $cms->saveHomepageSection($section, $validated, $request->user(), (bool) ($validated['publish_now'] ?? false)),
        ]);
    }

    public function navigation(WebsiteCmsService $cms): JsonResponse
    {
        $cms->ensureInitialContent();

        return response()->json([
            'success' => true,
            'message' => 'Navigation items retrieved.',
            'data' => CmsNavigationItem::query()->orderBy('location')->orderBy('display_order')->get(),
        ]);
    }

    public function storeNavigation(Request $request, WebsiteCmsService $cms): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['required', 'in:header,footer_quick,footer_services'],
            'parent_id' => ['nullable', 'integer', 'exists:cms_navigation_items,id'],
            'label' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500'],
            'is_external' => ['sometimes', 'boolean'],
            'is_visible' => ['sometimes', 'boolean'],
            'is_cta' => ['sometimes', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Navigation item created.',
            'data' => $cms->saveNavigationItem($validated, $request->user()),
        ], 201);
    }

    public function uploadMedia(Request $request, WebsiteCmsService $cms): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:500'],
            'folder' => ['nullable', 'string', 'max:60'],
        ]);

        $asset = $cms->uploadMedia($request->file('file'), $request->only(['alt_text', 'caption', 'folder']), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Media uploaded.',
            'data' => $asset,
        ], 201);
    }

    public function destroyMedia(Request $request, int $assetId, WebsiteCmsService $cms): JsonResponse
    {
        $asset = CmsMediaAsset::query()->findOrFail($assetId);
        $cms->deleteMedia($asset, $request->user());

        return response()->json(['success' => true, 'message' => 'Media deleted.']);
    }

    public function updateTestimonial(Request $request, int $reviewId, WebsiteCmsService $cms): JsonResponse
    {
        $review = Review::query()->findOrFail($reviewId);
        $validated = $request->validate([
            'is_featured_testimonial' => ['required', 'boolean'],
            'testimonial_order' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Testimonial display updated.',
            'data' => $cms->updateTestimonialDisplay($review, (bool) $validated['is_featured_testimonial'], (int) ($validated['testimonial_order'] ?? 0), $request->user()),
        ]);
    }

    public function inquiries(Request $request, WebsiteCmsService $cms): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Contact inquiries retrieved.',
            'data' => $cms->paginateInquiries($request->only(['status', 'search'])),
        ]);
    }

    public function updateInquiry(Request $request, int $inquiryId, WebsiteCmsService $cms): JsonResponse
    {
        $inquiry = ContactInquiry::query()->findOrFail($inquiryId);
        $validated = $request->validate([
            'status' => ['required', 'in:new,in_progress,replied,resolved,spam'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Inquiry updated.',
            'data' => $cms->updateInquiry($inquiry, $validated, $request->user()),
        ]);
    }
}
