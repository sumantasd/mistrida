<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-[#092D55]">Website & CMS</h1>
            <p class="text-sm text-slate-500 mt-0.5">Manage homepage sections, dynamic pages, navigation, footer, media, SEO, and contact inquiries.</p>
        </div>
        <a href="{{ route('website.home') }}" target="_blank" class="px-4 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold hover:bg-[#e56d00]">
            View Public Website →
        </a>
    </div>

    @if ($flashMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errorMessage }}</div>
    @endif

    <!-- 11 Submenu Tabs -->
    <div class="flex flex-wrap gap-1.5 border-b border-slate-200 pb-2">
        @foreach ([
            'dashboard' => 'Website Dashboard',
            'homepage' => 'Homepage Builder',
            'pages' => 'Pages Management',
            'navigation' => 'Header & Navigation',
            'footer' => 'Footer Management',
            'banners' => 'Banners & Sliders',
            'media' => 'Media Library',
            'testimonials' => 'Testimonials',
            'seo' => 'SEO Management',
            'inquiries' => 'Contact Inquiries',
            'settings' => 'Website Settings',
        ] as $tKey => $tLabel)
            <button type="button" wire:click="setTab('{{ $tKey }}')"
                class="px-3 py-1.5 text-xs font-semibold rounded-lg {{ $activeTab === $tKey ? 'bg-[#092D55] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                {{ $tLabel }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'dashboard')
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Published / Draft Pages</p><p class="text-2xl font-bold text-[#092D55] mt-1">{{ $stats['published_pages'] }} / {{ $stats['draft_pages'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Enabled Home Sections</p><p class="text-2xl font-bold text-[#092D55] mt-1">{{ $stats['enabled_sections'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Media Assets / Testimonials</p><p class="text-2xl font-bold text-[#FF7900] mt-1">{{ $stats['media_assets'] }} / {{ $stats['featured_testimonials'] }}</p></div>
            <div class="bg-white rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">New Contact Inquiries</p><p class="text-2xl font-bold text-emerald-600 mt-1">{{ $stats['new_inquiries'] }}</p></div>
        </div>
    @endif

    @if ($activeTab === 'homepage')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Order</th><th class="px-4 py-3">Section</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($sections as $sec)
                            <tr>
                                <td class="px-4 py-3">{{ $sec->display_order }}</td>
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $sec->title }} <div class="text-[11px] font-normal text-slate-400">{{ $sec->section_key }}</div></td>
                                <td class="px-4 py-3">{{ $sec->is_enabled ? 'Enabled' : 'Disabled' }} · {{ ucfirst($sec->status) }}</td>
                                <td class="px-4 py-3 text-right"><button type="button" wire:click="editSection({{ $sec->id }})" class="text-[#092D55] font-semibold">Edit</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Edit Homepage Section</h3>
                <input type="text" wire:model="secTitle" placeholder="Headline" class="w-full rounded-lg border-slate-200 text-xs" />
                <textarea wire:model="secSubtitle" rows="2" placeholder="Subtitle" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                <input type="text" wire:model="secBadge" placeholder="Badge text" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="secCtaLabel" placeholder="CTA Label" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="secCtaUrl" placeholder="CTA URL" class="w-full rounded-lg border-slate-200 text-xs" />
                <div class="flex items-center gap-4 text-xs">
                    <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="secEnabled" /> Enabled</label>
                    <input type="number" wire:model="secOrder" class="w-20 rounded-lg border-slate-200 text-xs" />
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="saveSection(false)" class="flex-1 px-3 py-2 rounded-lg border border-slate-200 text-xs font-semibold">Save Draft</button>
                    <button type="button" wire:click="saveSection(true)" class="flex-1 px-3 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold">Publish</button>
                </div>
            </div>
        </div>
    @endif

    @if ($activeTab === 'pages')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Title / Slug</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Actions</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($pages as $p)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $p->title }} <div class="text-[11px] font-normal text-slate-400">/{{ $p->slug }}</div></td>
                                <td class="px-4 py-3">{{ ucfirst($p->status) }}</td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    @if ($p->status === 'published')
                                        <a href="/{{ $p->slug }}" target="_blank" class="text-emerald-700 font-semibold">View</a>
                                    @endif
                                    <button type="button" wire:click="editPage({{ $p->id }})" class="text-[#092D55] font-semibold">Edit</button>
                                    <button type="button" wire:click="togglePublishPage({{ $p->id }})" class="text-[#FF7900] font-semibold">{{ $p->status === 'published' ? 'Unpublish' : 'Publish' }}</button>
                                    <button type="button" wire:click="deletePage({{ $p->id }})" class="text-red-600 font-semibold">Delete</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="p-3 border-t border-slate-100">{{ $pages->links() }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">{{ $editingPageId ? 'Edit Page' : 'Create Page' }}</h3>
                <input type="text" wire:model="pageTitle" placeholder="Page Title" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="pageSlug" placeholder="Slug" class="w-full rounded-lg border-slate-200 text-xs" />
                <textarea wire:model="pageExcerpt" rows="2" placeholder="Hero Description / Subtitle" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                <input type="file" wire:model="pageHeroImage" accept=".jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-600" />
                <textarea wire:model="pageContent" rows="4" placeholder="HTML Content" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                <select wire:model="pageStatus" class="w-full rounded-lg border-slate-200 text-xs">
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                </select>
                <input type="text" wire:model="pageSeoTitle" placeholder="SEO Title" class="w-full rounded-lg border-slate-200 text-xs" />
                <textarea wire:model="pageMetaDesc" rows="2" placeholder="Meta Description" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                <button type="button" wire:click="savePage" class="w-full px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold">Save Page</button>
            </div>
        </div>
    @endif

    @if (in_array($activeTab, ['navigation', 'footer'], true))
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                @if ($activeTab === 'navigation')
                    @php
                        $previewItems = $navItems->where('location', 'header')->whereNull('parent_id')->where('is_visible', true)->sortBy('display_order');
                    @endphp
                    <div class="bg-white rounded-xl border border-slate-200 p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Desktop Navigation Preview</p>
                        <div class="flex flex-wrap items-center gap-5 px-4 py-2.5 rounded-lg bg-[#F8FAFC] border border-slate-100 text-xs font-semibold text-[#092D55]">
                            @foreach ($previewItems as $pItem)
                                <span>{{ $pItem->label }} @if($pItem->is_external)<span class="text-[10px] text-slate-400">(&nearr;)</span>@endif</span>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Location</th><th class="px-4 py-3">Label & URL</th><th class="px-4 py-3">Order</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($navItems as $item)
                            <tr>
                                <td class="px-4 py-3">{{ $item->location }} @if($item->parent_id)<span class="text-[10px] text-slate-400">(Child)</span>@endif</td>
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $item->label }} <div class="text-[11px] font-normal text-slate-400">{{ $item->url }}</div></td>
                                <td class="px-4 py-3">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span>{{ $item->display_order }}</span>
                                        <button type="button" wire:click="moveNavItem({{ $item->id }}, 'up')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px]" title="Move Up">&uarr;</button>
                                        <button type="button" wire:click="moveNavItem({{ $item->id }}, 'down')" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px]" title="Move Down">&darr;</button>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button type="button" wire:click="toggleNavVisible({{ $item->id }})" class="font-semibold {{ $item->is_visible ? 'text-emerald-700' : 'text-slate-400' }}">{{ $item->is_visible ? 'Visible' : 'Hidden' }}</button>
                                    <button type="button" wire:click="editNavItem({{ $item->id }})" class="text-[#092D55] font-semibold">Edit</button>
                                    <button type="button" wire:click="deleteNavItem({{ $item->id }})" class="text-red-600 font-semibold">Delete</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">{{ $editingNavId ? 'Edit Link' : 'Add Link' }}</h3>
                @if ($activeTab === 'footer')
                    <select wire:model="navLocation" class="w-full rounded-lg border-slate-200 text-xs">
                        <option value="footer_quick">Footer Quick Links</option>
                        <option value="footer_services">Footer Service Links</option>
                        <option value="footer_support">Footer Support Links</option>
                    </select>
                @else
                    <select wire:model="navParentId" class="w-full rounded-lg border-slate-200 text-xs">
                        <option value="">Top-Level Menu Item</option>
                        @foreach ($navItems->where('location', 'header')->whereNull('parent_id') as $parentOpt)
                            <option value="{{ $parentOpt->id }}">Child of: {{ $parentOpt->label }}</option>
                        @endforeach
                    </select>
                @endif
                <input type="text" wire:model="navLabel" placeholder="Label" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="navUrl" placeholder="URL (/services or https://...)" class="w-full rounded-lg border-slate-200 text-xs" />
                <div class="flex gap-3 text-xs">
                    <label class="flex items-center gap-1"><input type="checkbox" wire:model="navVisible" /> Visible</label>
                    <label class="flex items-center gap-1"><input type="checkbox" wire:model="navCta" /> CTA</label>
                    <label class="flex items-center gap-1"><input type="checkbox" wire:model="navExternal" /> External</label>
                </div>
                <input type="number" wire:model="navOrder" placeholder="Order" class="w-full rounded-lg border-slate-200 text-xs" />
                <button type="button" wire:click="saveNavItem" class="w-full px-4 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold">{{ $editingNavId ? 'Update Link' : 'Add Link' }}</button>
            </div>
        </div>
    @endif

    @if ($activeTab === 'banners')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                @forelse ($banners as $b)
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2 text-xs">
                        <div><strong>{{ $b->title }}</strong> ({{ $b->display_position }})</div>
                        <span class="text-slate-500">{{ $b->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No banners configured.</p>
                @endforelse
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Add Banner</h3>
                <input type="text" wire:model="bannerTitle" placeholder="Title" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="bannerSubtitle" placeholder="Subtitle" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="bannerTargetUrl" placeholder="Target URL" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="file" wire:model="bannerImage" class="text-xs" />
                <button type="button" wire:click="saveBanner" class="w-full px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold">Save Banner</button>
            </div>
        </div>
    @endif

    @if ($activeTab === 'media')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <input type="text" wire:model.live.debounce.300ms="mediaSearch" placeholder="Search media..." class="w-full rounded-lg border-slate-200 text-xs" />
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @forelse ($mediaAssets as $m)
                        <div class="border border-slate-200 rounded-lg p-2 text-xs space-y-1">
                            <div class="font-semibold truncate">{{ $m->file_name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $m->mime_type }} · {{ round($m->file_size / 1024, 1) }} KB</div>
                            <button type="button" wire:click="deleteMedia({{ $m->id }})" class="text-red-600 font-semibold">Delete</button>
                        </div>
                    @empty
                        <p class="col-span-3 text-xs text-slate-400">No media assets uploaded.</p>
                    @endforelse
                </div>
                {{ $mediaAssets->links() }}
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Upload Image</h3>
                <input type="text" wire:model="mediaFolder" placeholder="Folder" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="text" wire:model="mediaAlt" placeholder="Alt text" class="w-full rounded-lg border-slate-200 text-xs" />
                <input type="file" wire:model="mediaFile" class="text-xs" />
                <button type="button" wire:click="uploadMedia" class="w-full px-4 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold">Upload</button>
            </div>
        </div>
    @endif

    @if ($activeTab === 'testimonials')
        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Customer / Service</th><th class="px-4 py-3">Rating & Review</th><th class="px-4 py-3">Featured</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($approvedReviews as $rev)
                        <tr>
                            <td class="px-4 py-3">{{ $rev->customer?->name }} ({{ $rev->service?->name }})</td>
                            <td class="px-4 py-3">{{ $rev->rating }}★ — {{ $rev->comment }}</td>
                            <td class="px-4 py-3">{{ $rev->is_featured_testimonial ? 'Featured' : 'Hidden' }}</td>
                            <td class="px-4 py-3 text-right"><button type="button" wire:click="toggleTestimonial({{ $rev->id }})" class="text-[#092D55] font-semibold">{{ $rev->is_featured_testimonial ? 'Unfeature' : 'Feature' }}</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">No approved reviews available.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($activeTab === 'seo')
        <div class="max-w-2xl bg-white rounded-xl border border-slate-200 p-6 space-y-3">
            <h3 class="text-sm font-bold text-[#092D55]">Global SEO & robots.txt</h3>
            <input type="text" wire:model="seoDefaultTitle" placeholder="Default SEO Title" class="w-full rounded-lg border-slate-200 text-xs" />
            <textarea wire:model="seoDefaultDesc" rows="2" placeholder="Default Meta Description" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
            <input type="text" wire:model="seoDefaultKeywords" placeholder="Default Keywords" class="w-full rounded-lg border-slate-200 text-xs" />
            <textarea wire:model="seoRobotsTxt" rows="4" class="w-full rounded-lg border-slate-200 text-xs font-mono"></textarea>
            <button type="button" wire:click="saveSeo" class="px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold">Save SEO Settings</button>
        </div>
    @endif

    @if ($activeTab === 'inquiries')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200"><tr><th class="px-4 py-3">Inquiry #</th><th class="px-4 py-3">Sender</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($inquiries as $inq)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-[#092D55]">{{ $inq->inquiry_number }}</td>
                                <td class="px-4 py-3">{{ $inq->name }} ({{ $inq->email }})</td>
                                <td class="px-4 py-3">{{ $inq->subject }}</td>
                                <td class="px-4 py-3">{{ ucfirst(str_replace('_', ' ', $inq->status)) }}</td>
                                <td class="px-4 py-3 text-right"><button type="button" wire:click="selectInquiry({{ $inq->id }})" class="text-[#092D55] font-semibold">Manage</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No inquiries found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="p-3 border-t border-slate-100">{{ $inquiries->links() }}</div>
            </div>
            @if ($selectedInquiryId)
                <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
                    <h3 class="text-sm font-bold text-[#092D55]">Update Inquiry</h3>
                    <select wire:model="inquiryStatus" class="w-full rounded-lg border-slate-200 text-xs">
                        @foreach (['new', 'in_progress', 'replied', 'resolved', 'spam'] as $st)
                            <option value="{{ $st }}">{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                        @endforeach
                    </select>
                    <textarea wire:model="inquiryNotes" rows="3" placeholder="Admin notes..." class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                    <button type="button" wire:click="updateInquiry" class="w-full px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold">Save</button>
                </div>
            @endif
        </div>
    @endif

    @if ($activeTab === 'settings')
        <div class="max-w-4xl bg-white rounded-xl border border-slate-200 p-6 space-y-6">
            <div>
                <h3 class="text-sm font-bold text-[#092D55] mb-3">Website & Footer Settings</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" wire:model="siteName" placeholder="Site Name" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="tagline" placeholder="Tagline" class="rounded-lg border-slate-200 text-xs" />
                    <input type="email" wire:model="contactEmail" placeholder="Official Email" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="contactPhone" placeholder="Official Phone" class="rounded-lg border-slate-200 text-xs" />
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
                    <input type="text" wire:model="companyName" placeholder="Company Name (e.g. Mistrida Technologies)" class="rounded-lg border-slate-200 text-xs" />
                    <input type="url" wire:model="websiteUrl" placeholder="Official Website URL (https://mistrida.com)" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="contactPinCode" placeholder="PIN Code (e.g. 741201)" class="rounded-lg border-slate-200 text-xs" />
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-3">
                    <input type="text" wire:model="grievanceOfficerName" placeholder="Grievance Officer Name (Optional / Pending)" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="grievanceOfficerDesignation" placeholder="Grievance Officer Designation (Optional)" class="rounded-lg border-slate-200 text-xs" />
                </div>
                <input type="text" wire:model="contactAddress" placeholder="Official Address" class="mt-3 w-full rounded-lg border-slate-200 text-xs" />
                <textarea wire:model="footerDescription" rows="2" placeholder="Footer Description" class="mt-3 w-full rounded-lg border-slate-200 text-xs"></textarea>
                <input type="text" wire:model="copyrightText" placeholder="Copyright Text" class="mt-3 w-full rounded-lg border-slate-200 text-xs" />
                <label class="mt-3 flex items-center gap-2 text-xs text-slate-700"><input type="checkbox" wire:model="maintenanceMode" /> Enable Public Maintenance Mode</label>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Desktop Header &amp; Branding</h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="headerEnabled" /> Header Enabled</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="headerSticky" /> Sticky Header</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="headerTopbarVisible" /> Show Top Bar</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="headerMainNavVisible" /> Show Main Nav</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="headerServicesMegaMenu" /> Services Mega Menu</label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-600 mb-1">Primary Logo (PNG/JPG/WEBP/SVG)</label>
                        <input type="file" wire:model="primaryLogoFile" accept=".png,.jpg,.jpeg,.webp,.svg" class="block w-full text-xs" />
                        @if ($logoPath)<p class="mt-1 text-[11px] text-slate-400">Current: {{ $logoPath }}</p>@endif
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 mb-1">Mobile Logo (Optional)</label>
                        <input type="file" wire:model="mobileLogoFile" accept=".png,.jpg,.jpeg,.webp,.svg" class="block w-full text-xs" />
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 mb-1">Logo Height (28–64 px)</label>
                        <input type="number" min="28" max="64" wire:model="logoHeightPx" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 mb-1">Logo Click Destination</label>
                        <input type="text" wire:model="logoDestinationUrl" placeholder="/" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Location &amp; Search Settings</h3>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="locationSelectorVisible" /> Show Location</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="locationGpsEnabled" /> GPS Detection</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="locationManualEnabled" /> Manual City Select</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="searchEnabled" /> Header Search</label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <input type="text" wire:model="locationDefaultCity" placeholder="Default City (optional)" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="searchPlaceholder" placeholder="Search Placeholder" class="rounded-lg border-slate-200 text-xs" />
                    <input type="number" min="3" max="12" wire:model="searchLimit" placeholder="Max Results (3-12)" class="rounded-lg border-slate-200 text-xs" />
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Top Bar Links &amp; Customer Actions</h3>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="space-y-1.5">
                        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" wire:model="topbarTrackBookingVisible" /> Track Booking</label>
                        <input type="text" wire:model="topbarTrackBookingLabel" class="w-full rounded-lg border-slate-200 text-xs" />
                        <input type="text" wire:model="topbarTrackBookingUrl" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div class="space-y-1.5">
                        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" wire:model="topbarHelpVisible" /> Help &amp; Support</label>
                        <input type="text" wire:model="topbarHelpLabel" class="w-full rounded-lg border-slate-200 text-xs" />
                        <input type="text" wire:model="topbarHelpUrl" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div class="space-y-1.5">
                        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" wire:model="topbarPartnerVisible" /> Become a Mistri</label>
                        <input type="text" wire:model="topbarPartnerLabel" class="w-full rounded-lg border-slate-200 text-xs" />
                        <input type="text" wire:model="topbarPartnerUrl" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs pt-2">
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="loginVisible" /> Show Login</label>
                    <input type="text" wire:model="loginLabel" placeholder="Login Label" class="rounded-lg border-slate-200 text-xs" />
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="registerVisible" /> Show Register</label>
                    <input type="text" wire:model="registerLabel" placeholder="Register Label" class="rounded-lg border-slate-200 text-xs" />
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Social Media Links</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    @foreach ([
                        ['facebookVisible', 'facebookUrl', 'Facebook URL'],
                        ['instagramVisible', 'instagramUrl', 'Instagram URL'],
                        ['youtubeVisible', 'youtubeUrl', 'YouTube URL'],
                        ['linkedinVisible', 'linkedinUrl', 'LinkedIn URL'],
                        ['xVisible', 'xUrl', 'X (Twitter) URL'],
                    ] as [$visProp, $urlProp, $ph])
                        <div class="flex items-center gap-2">
                            <input type="checkbox" wire:model="{{ $visProp }}" />
                            <input type="url" wire:model="{{ $urlProp }}" placeholder="{{ $ph }}" class="flex-1 rounded-lg border-slate-200 text-xs" />
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-3">
                <h3 class="text-sm font-bold text-[#092D55]">Footer Design, Inquiry Card &amp; Trust Bar</h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="footerEnabled" /> Footer Enabled</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="footerServicesVisible" /> Show Popular Services</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="footerInquiryVisible" /> Show Inquiry Card</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="footerLegalVisible" /> Show Legal &amp; Policies</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="footerWavesVisible" /> Orange Wave Accents</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="footerTrustVisible" /> Show Trust Bar</label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-600 mb-1">Footer Logo (Optional)</label>
                        <input type="file" wire:model="footerLogoFile" accept=".png,.jpg,.jpeg,.webp,.svg" class="block w-full text-xs" />
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 mb-1">Popular Services Limit (2–10)</label>
                        <input type="number" min="2" max="10" wire:model="footerServicesLimit" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <input type="text" wire:model="footerInquiryHeading" placeholder="Inquiry Card Heading" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="footerInquiryCtaLabel" placeholder="Inquiry Button Label" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="footerInquiryCtaUrl" placeholder="Inquiry Button URL" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="footerInquiryDescription" placeholder="Inquiry Description" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="footerTrust1" placeholder="Trust Statement 1" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="footerTrust2" placeholder="Trust Statement 2" class="rounded-lg border-slate-200 text-xs" />
                    <input type="text" wire:model="footerTrust3" placeholder="Trust Statement 3" class="rounded-lg border-slate-200 text-xs" />
                </div>
            </div>

            {{-- Card A: Footer Legal & Policies Management --}}
            @php
                $cmsPagesBySlug = ($allCmsPages ?? collect())->keyBy('slug');
                $legalSlots = [
                    ['Privacy Policy', 'footerLegalPrivacyVisible', 'footerLegalPrivacyLabel', 'footerLegalPrivacySlug', 'footerLegalPrivacyOrder'],
                    ['Terms & Conditions', 'footerLegalTermsVisible', 'footerLegalTermsLabel', 'footerLegalTermsSlug', 'footerLegalTermsOrder'],
                    ['Cancellation & Refund Policy', 'footerLegalRefundVisible', 'footerLegalRefundLabel', 'footerLegalRefundSlug', 'footerLegalRefundOrder'],
                ];
                $legalPreviewItems = collect($legalSlots)->map(function ($slot) use ($cmsPagesBySlug) {
                    $vis = $this->{$slot[1]};
                    $label = trim((string) $this->{$slot[2]});
                    $slug = trim((string) $this->{$slot[3]});
                    $order = (int) $this->{$slot[4]};
                    $page = $cmsPagesBySlug->get($slug);
                    return [
                        'visible' => $vis,
                        'published' => $page && $page->status === 'published',
                        'label' => $label,
                        'slug' => $slug,
                        'order' => $order,
                    ];
                })->filter(fn ($i) => $i['visible'] && $i['published'])->sortBy('order')->values();
            @endphp
            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-[#092D55]">Footer Settings — Legal &amp; Policies</h3>
                        <p class="text-[11px] text-slate-500">Manage footer policy links, labels, CMS page destinations, and order. Draft or unpublished CMS pages are never shown publicly.</p>
                    </div>
                    <button type="button" wire:click="saveFooterLegalSettings" wire:loading.attr="disabled" wire:target="saveFooterLegalSettings" class="px-4 py-2 rounded-lg bg-[#FF6B00] hover:bg-[#e55f00] disabled:opacity-60 text-white text-xs font-semibold cursor-pointer shrink-0">
                        <span wire:loading.remove wire:target="saveFooterLegalSettings">Save Legal &amp; Policies</span>
                        <span wire:loading wire:target="saveFooterLegalSettings">Saving...</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-5 text-xs">
                    <label class="flex items-center gap-2 font-semibold text-slate-700"><input type="checkbox" wire:model.live="footerLegalVisible" /> Enable Legal &amp; Policies Section</label>
                    <label class="flex items-center gap-2 font-semibold text-slate-700"><input type="checkbox" wire:model.live="footerLegalHeadingVisible" /> Show &ldquo;Legal &amp; Policies&rdquo; Heading</label>
                </div>

                <div class="space-y-2.5">
                    @foreach ($legalSlots as [$slotTitle, $visProp, $labelProp, $slugProp, $orderProp])
                        @php
                            $selectedSlug = $this->{$slugProp};
                            $selectedPage = $cmsPagesBySlug->get($selectedSlug);
                            $isPublished = $selectedPage && $selectedPage->status === 'published';
                        @endphp
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center bg-white p-3 rounded-lg border border-slate-200 text-xs">
                            <div class="md:col-span-3 flex items-center gap-2">
                                <input type="checkbox" wire:model.live="{{ $visProp }}" />
                                <div>
                                    <p class="font-bold text-[#092D55]">{{ $slotTitle }}</p>
                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $isPublished ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                        {{ $isPublished ? 'Published' : 'Draft — Hidden Publicly' }}
                                    </span>
                                </div>
                            </div>
                            <div class="md:col-span-3">
                                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Display Label</label>
                                <input type="text" wire:model.live="{{ $labelProp }}" class="w-full rounded-lg border-slate-200 text-xs" />
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Destination CMS Page</label>
                                <select wire:model.live="{{ $slugProp }}" class="w-full rounded-lg border-slate-200 text-xs">
                                    @foreach (($allCmsPages ?? collect()) as $cmsOption)
                                        <option value="{{ $cmsOption->slug }}">{{ $cmsOption->title }} (/{{ $cmsOption->slug }}) [{{ ucfirst($cmsOption->status) }}]</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Order</label>
                                <input type="number" min="1" max="10" wire:model.live="{{ $orderProp }}" class="w-full rounded-lg border-slate-200 text-xs" />
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="rounded-lg bg-[#061F36] text-white px-4 py-3 text-xs">
                    <p class="text-[10px] uppercase tracking-wider text-white/60 mb-1.5">Public Footer Legal Preview (Published Only)</p>
                    @if (! $footerLegalVisible)
                        <p class="text-white/60 italic">Legal &amp; Policies section is currently disabled.</p>
                    @elseif ($legalPreviewItems->isEmpty())
                        <p class="text-amber-300 italic">No published legal pages are currently visible in the public footer.</p>
                    @else
                        <div class="flex flex-wrap items-center gap-4">
                            @if ($footerLegalHeadingVisible)
                                <span class="font-extrabold uppercase tracking-wider text-white">Legal &amp; Policies</span>
                            @endif
                            @foreach ($legalPreviewItems as $pItem)
                                <span class="inline-flex items-center gap-1.5 text-white/85"><span class="text-[#FF6B00]">&bull;</span> {{ $pItem['label'] }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Card B: Footer Follow Us — Social Media Management --}}
            @php
                $socialPlatforms = [
                    ['Facebook', 'facebookUrl', 'footerFacebookVisible', 'footerFacebookIconVisible', 'footerFacebookOrder', 'f'],
                    ['Instagram', 'instagramUrl', 'footerInstagramVisible', 'footerInstagramIconVisible', 'footerInstagramOrder', 'ig'],
                    ['YouTube', 'youtubeUrl', 'footerYoutubeVisible', 'footerYoutubeIconVisible', 'footerYoutubeOrder', 'yt'],
                    ['LinkedIn', 'linkedinUrl', 'footerLinkedinVisible', 'footerLinkedinIconVisible', 'footerLinkedinOrder', 'in'],
                    ['X (Twitter)', 'xUrl', 'footerXVisible', 'footerXIconVisible', 'footerXOrder', 'x'],
                ];
                $socialPreviewItems = collect($socialPlatforms)->map(function ($sp) {
                    $url = trim((string) $this->{$sp[1]});
                    $valid = $url !== '' && preg_match('/^https?:\/\//i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
                    return [
                        'name' => $sp[0],
                        'url' => $url,
                        'valid' => $valid,
                        'visible' => (bool) $this->{$sp[2]},
                        'icon' => (bool) $this->{$sp[3]},
                        'order' => (int) $this->{$sp[4]},
                        'badge' => $sp[5],
                    ];
                })->filter(fn ($i) => $i['visible'] && $i['valid'])->sortBy('order')->values();
            @endphp
            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-[#092D55]">Footer Settings — Follow Us (Social Media)</h3>
                        <p class="text-[11px] text-slate-500">Control footer social visibility, icon display, URLs, and ordering independently from the header topbar.</p>
                    </div>
                    <button type="button" wire:click="saveFooterSocialSettings" wire:loading.attr="disabled" wire:target="saveFooterSocialSettings" class="px-4 py-2 rounded-lg bg-[#FF6B00] hover:bg-[#e55f00] disabled:opacity-60 text-white text-xs font-semibold cursor-pointer shrink-0">
                        <span wire:loading.remove wire:target="saveFooterSocialSettings">Save Follow Us Settings</span>
                        <span wire:loading wire:target="saveFooterSocialSettings">Saving...</span>
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center text-xs">
                    <label class="flex items-center gap-2 font-semibold text-slate-700"><input type="checkbox" wire:model.live="footerSocialVisible" /> Enable Follow Us Section in Footer</label>
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Section Heading</label>
                        <input type="text" wire:model.live="footerSocialHeading" placeholder="Follow Us" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                </div>

                <div class="space-y-2.5">
                    @foreach ($socialPlatforms as [$spName, $urlProp, $visProp, $iconProp, $orderProp, $badge])
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center bg-white p-3 rounded-lg border border-slate-200 text-xs">
                            <div class="md:col-span-2 flex items-center gap-2">
                                <input type="checkbox" wire:model.live="{{ $visProp }}" />
                                <span class="font-bold text-[#092D55]">{{ $spName }}</span>
                            </div>
                            <div class="md:col-span-5">
                                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Profile URL (https://...)</label>
                                <input type="url" wire:model.live="{{ $urlProp }}" placeholder="https://..." class="w-full rounded-lg border-slate-200 text-xs" />
                            </div>
                            <div class="md:col-span-3 flex items-center gap-2 pt-3 md:pt-0">
                                <input type="checkbox" wire:model.live="{{ $iconProp }}" />
                                <span class="text-slate-700 font-semibold">Show Icon</span>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Order</label>
                                <input type="number" min="1" max="10" wire:model.live="{{ $orderProp }}" class="w-full rounded-lg border-slate-200 text-xs" />
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="rounded-lg bg-[#061F36] text-white px-4 py-3 text-xs">
                    <p class="text-[10px] uppercase tracking-wider text-white/60 mb-1.5">Public Footer Follow Us Preview</p>
                    @if (! $footerSocialVisible)
                        <p class="text-white/60 italic">Follow Us section is currently disabled in footer.</p>
                    @elseif ($socialPreviewItems->isEmpty())
                        <p class="text-white/60 italic">No enabled social platforms with valid URLs configured yet.</p>
                    @else
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="font-bold text-white/80 mr-1">{{ trim($footerSocialHeading) !== '' ? $footerSocialHeading : 'Follow Us' }}</span>
                            @foreach ($socialPreviewItems as $sPrev)
                                @if ($sPrev['icon'])
                                    <span class="w-8 h-8 rounded-lg bg-white/10 border border-white/15 inline-flex items-center justify-center text-white" title="{{ $sPrev['name'] }}">
                                        @if ($sPrev['badge'] === 'f')
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M13.5 22v-8h2.7l.4-3h-3.1V9.1c0-.9.3-1.5 1.6-1.5h1.6V4.9c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.4-4 4.1V11H7.7v3h2.6v8h3.2z"/></svg>
                                        @elseif ($sPrev['badge'] === 'ig')
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
                                        @elseif ($sPrev['badge'] === 'yt')
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M21.5 7.5a2.7 2.7 0 00-1.9-1.9C17.9 5.1 12 5.1 12 5.1s-5.9 0-7.6.5A2.7 2.7 0 002.5 7.5 28 28 0 002 12a28 28 0 00.5 4.5 2.7 2.7 0 001.9 1.9c1.7.5 7.6.5 7.6.5s5.9 0 7.6-.5a2.7 2.7 0 001.9-1.9A28 28 0 0022 12a28 28 0 00-.5-4.5zM10 15V9l5 3-5 3z"/></svg>
                                        @elseif ($sPrev['badge'] === 'in')
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M6.9 8.5a1.9 1.9 0 110-3.8 1.9 1.9 0 010 3.8zM5.3 19.5V10h3.2v9.5H5.3zm5.2 0V10h3.1v1.3h.1c.4-.8 1.5-1.6 3.1-1.6 3.3 0 3.9 2.2 3.9 5v4.8h-3.2v-4.2c0-1 0-2.3-1.4-2.3s-1.6 1.1-1.6 2.2v4.3h-3.2z"/></svg>
                                        @else
                                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.2 3H21l-6.5 7.4L22 21h-5.9l-4.6-6-5.3 6H3.4l7-8L3 3h6l4.2 5.5L18.2 3zm-1 16.2h1.6L8 4.7H6.3l10.9 14.5z"/></svg>
                                        @endif
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-lg bg-white/10 border border-white/15 inline-flex items-center text-[11px] font-semibold">{{ $sPrev['name'] }}</span>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Card C: Homepage App Promotion Section --}}
            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-[#092D55]">Homepage — App Promotion Section</h3>
                        <p class="text-[11px] text-slate-500">Configure &ldquo;Get the Mistri Da App&rdquo; heading, description, illustration, and download URL or Coming Soon label.</p>
                    </div>
                    <button type="button" wire:click="saveAppPromoSettings" wire:loading.attr="disabled" wire:target="saveAppPromoSettings" class="px-4 py-2 rounded-lg bg-[#FF6B00] hover:bg-[#e55f00] disabled:opacity-60 text-white text-xs font-semibold cursor-pointer shrink-0">
                        <span wire:loading.remove wire:target="saveAppPromoSettings">Save App Promotion</span>
                        <span wire:loading wire:target="saveAppPromoSettings">Saving...</span>
                    </button>
                </div>

                <label class="flex items-center gap-2 text-xs font-semibold text-slate-700"><input type="checkbox" wire:model.live="appPromoEnabled" /> Enable App Promotion Section</label>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Heading</label>
                        <input type="text" wire:model="appPromoHeading" placeholder="Get the Mistri Da App" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Android App Download URL (Optional)</label>
                        <input type="url" wire:model="appPromoDownloadUrl" placeholder="https://play.google.com/store/apps/..." class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Download Button Label</label>
                        <input type="text" wire:model="appPromoButtonLabel" placeholder="Download the App" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Coming Soon Label (when URL is blank)</label>
                        <input type="text" wire:model="appPromoComingSoonLabel" placeholder="Coming Soon" class="w-full rounded-lg border-slate-200 text-xs" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Description</label>
                        <textarea wire:model="appPromoDescription" rows="2" class="w-full rounded-lg border-slate-200 text-xs"></textarea>
                    </div>
                    <div class="sm:col-span-2 flex flex-wrap items-center gap-4">
                        @php
                            $appImgPreview = $appPromoImageFile && method_exists($appPromoImageFile, 'temporaryUrl')
                                ? $appPromoImageFile->temporaryUrl()
                                : (app(\App\Services\Media\MediaStorageService::class)->publicUrl($appPromoImagePath, asset('images/website/app-mockup.jpg')) ?? asset('images/website/app-mockup.jpg'));
                        @endphp
                        <img src="{{ $appImgPreview }}" alt="App Illustration" class="h-16 w-20 rounded-xl object-cover border border-slate-200 bg-white" />
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Upload / Replace Illustration</label>
                            <input type="file" wire:model="appPromoImageFile" accept=".jpg,.jpeg,.png,.webp" class="w-full text-xs" />
                        </div>
                    </div>
                </div>
            </div>

            <button type="button" wire:click="saveSettings" wire:loading.attr="disabled" wire:target="saveSettings" class="px-5 py-2.5 rounded-lg bg-[#092D55] disabled:opacity-60 text-white text-xs font-semibold cursor-pointer">
                <span wire:loading.remove wire:target="saveSettings">Save All Header &amp; Website Settings</span>
                <span wire:loading wire:target="saveSettings">Saving...</span>
            </button>
        </div>
    @endif
</div>
