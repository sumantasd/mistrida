<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFaq;
use App\Models\Skill;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OfficialServiceCatalogueSeeder extends Seeder
{
    /**
     * Authoritative 14 Main Categories and 55 Subcategories for Mistri Da.
     *
     * @return list<array{
     *     name: string,
     *     slug: string,
     *     description: string,
     *     icon_path: string,
     *     sort_order: int,
     *     subcategories: list<array{name: string, description: string}>
     * }>
     */
    public static function definition(): array
    {
        return [
            [
                'name' => 'Electrical Service',
                'slug' => 'electrical-service',
                'description' => 'Certified residential and commercial electrical installation, fault diagnosis, switches, fans, wiring, MCB, inverter, UPS, and security fittings.',
                'icon_path' => 'images/website/service-electrical.jpg',
                'sort_order' => 1,
                'subcategories' => [
                    ['name' => 'Switches & Sockets', 'description' => 'Installation, replacement, and repair of modular switches, power sockets, regulators, and switchboards.'],
                    ['name' => 'Fans & Lights', 'description' => 'Ceiling fan, exhaust fan, chandelier, tube light, LED panel, and decorative lighting installation and repair.'],
                    ['name' => 'Wiring & MCB', 'description' => 'Internal/external house wiring, short-circuit troubleshooting, MCB/RCCB/DB box installation and load balancing.'],
                    ['name' => 'Inverter & UPS', 'description' => 'Single/double battery inverter and home UPS installation, changeover wiring, and backup fault checks.'],
                    ['name' => 'Doorbell & Security', 'description' => 'Video doorbell, chime, smart lock wiring, motion sensor lights, and CCTV power/cable setup.'],
                ],
            ],
            [
                'name' => 'Plumbing Service',
                'slug' => 'plumbing-service',
                'description' => 'Complete home plumbing repair and installation covering taps, mixers, basins, sanitaryware, drainage clearance, water tanks, and motors.',
                'icon_path' => 'images/website/service-plumbing.jpg',
                'sort_order' => 2,
                'subcategories' => [
                    ['name' => 'Taps & Mixers', 'description' => 'Wall mixer, diverter, angle cock, pillar tap, and shower head repair, cartridge replacement, and installation.'],
                    ['name' => 'Basin & Sink', 'description' => 'Washbasin, kitchen sink, bottle trap, waste coupling, and inlet/outlet pipe installation and leakage repair.'],
                    ['name' => 'Toilet & Sanitary', 'description' => 'Western/Indian commode installation, flush tank repair, jet spray, health faucet, and seat cover replacement.'],
                    ['name' => 'Drainage & Blockage', 'description' => 'Kitchen sink, bathroom floor trap, balcony drain, and main pipeline choke clearing and descaling.'],
                    ['name' => 'Water Tank & Motor', 'description' => 'Overhead/underground water tank connection, float valve, monoblock/submersible motor installation and pipeline repair.'],
                ],
            ],
            [
                'name' => 'AC Service & Repair',
                'slug' => 'ac-service-repair',
                'description' => 'Split and window AC foam-jet servicing, cooling repair, refrigerant gas refilling, and professional installation or uninstallation.',
                'icon_path' => 'images/website/service-ac.jpg',
                'sort_order' => 3,
                'subcategories' => [
                    ['name' => 'AC Servicing', 'description' => 'Foam-jet indoor/outdoor coil cleaning, filter wash, drain tray flush, and airflow/cooling performance check.'],
                    ['name' => 'AC Repair', 'description' => 'Cooling issue diagnosis, PCB repair, capacitor/fan motor/thermostat replacement, and water leakage fixes.'],
                    ['name' => 'Gas Refilling', 'description' => 'Nitrogen pressure leak test, vacuuming, and refrigerant gas top-up or full refilling for Split and Window ACs.'],
                    ['name' => 'Installation & Uninstallation', 'description' => 'Safe indoor/outdoor unit mounting, copper piping connection, core cutting coordination, and shifting uninstallation.'],
                ],
            ],
            [
                'name' => 'Appliance Repair',
                'slug' => 'appliance-repair',
                'description' => 'Doorstep diagnostics and repair for washing machines, microwave ovens, geysers, kitchen chimneys, hobs, TVs, and small home appliances.',
                'icon_path' => 'images/website/service-appliance.jpg',
                'sort_order' => 4,
                'subcategories' => [
                    ['name' => 'Washing Machine', 'description' => 'Front-load, top-load, and semi-automatic washing machine spin, drain, drum, PCB, and inlet valve repair.'],
                    ['name' => 'Microwave Oven', 'description' => 'Solo, grill, and convection microwave heating, magnetron, touchpad, turntable, and door switch repair.'],
                    ['name' => 'Geyser / Water Heater', 'description' => 'Instant and storage geyser installation, heating element/thermostat replacement, and tank leakage inspection.'],
                    ['name' => 'Kitchen Chimney & Hob', 'description' => 'Auto-clean chimney deep servicing, suction motor repair, and multi-burner gas hob/ignition servicing.'],
                    ['name' => 'TV & Small Appliances', 'description' => 'LED/Smart TV wall mounting and power/display diagnosis, plus mixer-grinder, iron, and induction cooktop repair.'],
                ],
            ],
            [
                'name' => 'Refrigerator Service',
                'slug' => 'refrigerator-service',
                'description' => 'Specialized single-door, double-door, and side-by-side refrigerator cooling repair, gas charging, and genuine spare parts replacement.',
                'icon_path' => 'images/website/categories/refrigerator-service.webp',
                'sort_order' => 5,
                'subcategories' => [
                    ['name' => 'Cooling & Gas Issues', 'description' => 'Frost buildup, low cooling, compressor overload, sealed system leak detection, and refrigerant gas charging.'],
                    ['name' => 'Parts Replacement', 'description' => 'Thermostat, relay, OLP, defrost heater, bimetal sensor, fan motor, and door gasket replacement.'],
                    ['name' => 'Single & Double Door Servicing', 'description' => 'Complete preventive checkup, condenser cleaning, drain line clearing, and inverter fridge diagnostics.'],
                ],
            ],
            [
                'name' => 'RO / Water Purifier',
                'slug' => 'ro-water-purifier',
                'description' => 'RO, UV, and UF water purifier servicing, sediment/carbon/membrane filter replacement, TDS calibration, and wall installation.',
                'icon_path' => 'images/website/categories/ro-water-purifier.webp',
                'sort_order' => 6,
                'subcategories' => [
                    ['name' => 'RO Servicing', 'description' => 'Complete RO purifier cleaning, storage tank sanitization, pump pressure check, and output TDS/pH testing.'],
                    ['name' => 'Filter & Candle Change', 'description' => 'Pre-filter spun candle, sediment, pre/post carbon, UF, UV lamp, and RO membrane kit replacement.'],
                    ['name' => 'Installation & Uninstallation', 'description' => 'New RO wall mounting, inlet diverter valve fitting, reject line setup, and safe shifting uninstallation.'],
                ],
            ],
            [
                'name' => 'Carpentry Service',
                'slug' => 'carpentry-service',
                'description' => 'Skilled residential carpentry for doors, windows, locks, handles, modular furniture assembly, and custom woodwork fittings.',
                'icon_path' => 'images/website/categories/carpentry-service.webp',
                'sort_order' => 7,
                'subcategories' => [
                    ['name' => 'Doors & Windows', 'description' => 'Wooden door planing, hinge alignment, door stopper, mesh/window frame repair, and creaking fixes.'],
                    ['name' => 'Locks & Handles', 'description' => 'Mortise lock, main door deadbolt, cylindrical lock, cupboard lock, and handle installation or replacement.'],
                    ['name' => 'Furniture Assembly & Repair', 'description' => 'Bed, wardrobe, study table, dining set, and modular flat-pack assembly, joint strengthening, and channel repair.'],
                    ['name' => 'Woodwork & Fittings', 'description' => 'Curtain rod, wall shelf, TV unit mounting, cabinet soft-close hinges, and custom hardware fittings.'],
                ],
            ],
            [
                'name' => 'Painting Service',
                'slug' => 'painting-service',
                'description' => 'Clean and supervised interior painting, exterior weatherproof coatings, damp waterproofing treatment, and wood or metal polishing.',
                'icon_path' => 'images/website/service-painting.jpg',
                'sort_order' => 8,
                'subcategories' => [
                    ['name' => 'Interior Painting', 'description' => 'Full home or single room putty, primer, emulsion, texture wall, and ceiling painting with floor masking.'],
                    ['name' => 'Exterior Painting', 'description' => 'Weatherproof exterior wall coating, crack filling, primer application, and balcony/facade repainting.'],
                    ['name' => 'Waterproofing & Damp Repair', 'description' => 'Wall seepage inspection, damp-proof chemical coating, bathroom/terrace grouting, and efflorescence treatment.'],
                    ['name' => 'Wood & Metal Polish', 'description' => 'PU/melamine wood polish for doors and furniture, plus enamel/anti-rust painting for grilles and gates.'],
                ],
            ],
            [
                'name' => 'Cleaning Service',
                'slug' => 'cleaning-service',
                'description' => 'Mechanized deep cleaning for full homes, kitchens, bathrooms, upholstery/mattresses, and overhead or underground water tanks.',
                'icon_path' => 'images/website/service-cleaning.jpg',
                'sort_order' => 9,
                'subcategories' => [
                    ['name' => 'Full Home Deep Cleaning', 'description' => 'Room-by-room floor scrubbing, window tracks, fans, cobweb removal, furniture wiping, and sanitization.'],
                    ['name' => 'Kitchen Deep Cleaning', 'description' => 'Degreasing of chimney hood, tiles, cabinets, countertop, exhaust fan, and sink descaling.'],
                    ['name' => 'Bathroom Deep Cleaning', 'description' => 'Hard-water stain removal, tile/grout scrubbing, sanitaryware disinfection, mirror, and glass partition cleaning.'],
                    ['name' => 'Sofa, Carpet & Mattress Cleaning', 'description' => 'Dry vacuuming, fabric shampooing, stain spotting, and extraction for sofas, carpets, and mattresses.'],
                    ['name' => 'Water Tank Cleaning', 'description' => 'Mechanized dewatering, sludge removal, high-pressure wall jetting, and safe antibacterial tank rinsing.'],
                ],
            ],
            [
                'name' => 'Pest Control Service',
                'slug' => 'pest-control-service',
                'description' => 'Safety-trained and licensed pest management treatments for cockroaches, ants, termites, bedbugs, rodents, and mosquitoes using approved formulations and protective protocols.',
                'icon_path' => 'images/website/categories/pest-control-service.webp',
                'sort_order' => 10,
                'subcategories' => [
                    ['name' => 'Cockroach & Ant Control', 'description' => 'Odourless gel baiting and residual spray treatment for kitchen cabinets, drains, and utility zones by safety-certified technicians.'],
                    ['name' => 'Termite Control', 'description' => 'Pre/post-construction drill-fill-seal chemical barrier treatment for wooden frames, walls, and flooring.'],
                    ['name' => 'Bedbug Control', 'description' => 'Targeted two-round spray and crevice treatment for mattresses, bed frames, and upholstery with safety re-entry guidance.'],
                    ['name' => 'Rodent & Mosquito Control', 'description' => 'Humane/bait-station rodent control and indoor/outdoor mosquito misting or larvicidal treatment.'],
                ],
            ],
            [
                'name' => 'Home Shifting & Moving',
                'slug' => 'home-shifting-moving',
                'description' => 'End-to-end local and intercity household shifting, single-item furniture transport, and trained packing or unpacking support.',
                'icon_path' => 'images/website/categories/home-shifting-moving.webp',
                'sort_order' => 11,
                'subcategories' => [
                    ['name' => 'Local House Shifting', 'description' => 'Within-city 1BHK to 4BHK shifting with multi-layer packing, loading, closed-body transport, and unloading.'],
                    ['name' => 'Intercity Shifting', 'description' => 'Door-to-door domestic relocation with protective crating, transit tracking, and scheduled delivery.'],
                    ['name' => 'Furniture & Single Item Moving', 'description' => 'Safe pickup and delivery of individual appliances, sofas, beds, wardrobes, or fragile heavy items.'],
                    ['name' => 'Packing & Unpacking Only', 'description' => 'Trained packing crew with cartons, bubble wrap, and stretch film for packing or post-move unpacking.'],
                ],
            ],
            [
                'name' => 'Driver Service',
                'slug' => 'driver-service',
                'description' => 'Background-verified and licensed car drivers for hourly local errands, outstation trips, and monthly or permanent chauffeur needs.',
                'icon_path' => 'images/website/service-driver.jpg',
                'sort_order' => 12,
                'subcategories' => [
                    ['name' => 'Hourly / Local Driver', 'description' => 'On-demand licensed driver for city commutes, shopping, airport drops, and daily errands in your car.'],
                    ['name' => 'Outstation Driver', 'description' => 'Experienced highway driver for round-trip or one-way intercity travel in manual and automatic vehicles.'],
                    ['name' => 'Monthly / Permanent Driver', 'description' => 'Dedicated full-time or part-time verified chauffeur placement for daily family or office commutes.'],
                ],
            ],
            [
                'name' => 'Cook Service',
                'slug' => 'cook-service',
                'description' => 'Hygienic and verified home cooks for daily Indian meals, house party & event catering preparation, and monthly cook subscriptions.',
                'icon_path' => 'images/website/service-cooking.jpg',
                'sort_order' => 13,
                'subcategories' => [
                    ['name' => 'Daily Home Cook', 'description' => 'One-time or regular visit home cook for breakfast, lunch, and dinner preparation in your kitchen.'],
                    ['name' => 'Party & Event Cook', 'description' => 'Experienced cook for birthdays, pujas, and family gatherings with multi-course menu preparation.'],
                    ['name' => 'Monthly Cook Subscription', 'description' => 'Scheduled monthly home cook plan with verified replacement support and hygiene standards.'],
                ],
            ],
            [
                'name' => 'Patient Care & Attendant',
                'slug' => 'patient-care-attendant',
                'description' => 'Non-medical home attendant and personal care assistance for elderly support, daily living help, and post-surgery recovery assistance. Caregivers are background-verified attendants, not licensed doctors or medical nurses.',
                'icon_path' => 'images/website/service-patient-care.jpg',
                'sort_order' => 14,
                'subcategories' => [
                    ['name' => 'Elderly Care', 'description' => 'Compassionate non-medical companionship, mobility support, meal assistance, and daily routine help for senior citizens.'],
                    ['name' => 'Post-Surgery & Patient Care', 'description' => 'Non-clinical home attendant support for recovery assistance, hygiene care, feeding support, and prescribed schedule reminders.'],
                    ['name' => '12-Hour & 24-Hour Attendant', 'description' => 'Dedicated day-shift, night-shift, or live-in 24-hour background-verified home care attendant shifts.'],
                ],
            ],
        ];
    }

    /**
     * Idempotently synchronize the official 14 categories, 55 subcategories, and matching skills.
     * Existing active statuses, services, bookings, and relationships are preserved.
     * Newly created categories/subcategories default to inactive until explicitly enabled by Admin.
     *
     * @return array{categories_created: int, categories_updated: int, subcategories_created: int, subcategories_updated: int, skills_synced: int}
     */
    public function syncCatalogue(bool $activateNew = false): array
    {
        $stats = [
            'categories_created' => 0,
            'categories_updated' => 0,
            'subcategories_created' => 0,
            'subcategories_updated' => 0,
            'skills_synced' => 0,
        ];

        DB::transaction(function () use ($activateNew, &$stats): void {
            foreach (self::definition() as $catDef) {
                $category = ServiceCategory::withTrashed()
                    ->whereNull('parent_id')
                    ->where(function ($q) use ($catDef) {
                        $q->where('slug', $catDef['slug'])
                            ->orWhereRaw('LOWER(name) = ?', [strtolower($catDef['name'])]);
                    })
                    ->first();

                if ($category !== null) {
                    if ($category->trashed()) {
                        $category->restore();
                    }

                    $category->forceFill([
                        'name' => $catDef['name'],
                        'slug' => $catDef['slug'],
                        'description' => $catDef['description'],
                        'icon_path' => $category->icon_path ?: $catDef['icon_path'],
                        'sort_order' => $catDef['sort_order'],
                    ])->save();

                    $stats['categories_updated']++;
                } else {
                    $category = ServiceCategory::create([
                        'parent_id' => null,
                        'name' => $catDef['name'],
                        'slug' => $catDef['slug'],
                        'description' => $catDef['description'],
                        'icon_path' => $catDef['icon_path'],
                        'sort_order' => $catDef['sort_order'],
                        'is_active' => $activateNew,
                    ]);

                    $stats['categories_created']++;
                }

                foreach ($catDef['subcategories'] as $subIndex => $subDef) {
                    $subSlug = Str::slug($catDef['slug'].'-'.$subDef['name']);
                    $legacySubSlug = Str::slug($subDef['name']);

                    $subcategory = ServiceCategory::withTrashed()
                        ->where('parent_id', $category->id)
                        ->where(function ($q) use ($subSlug, $legacySubSlug, $subDef) {
                            $q->where('slug', $subSlug)
                                ->orWhere('slug', $legacySubSlug)
                                ->orWhereRaw('LOWER(name) = ?', [strtolower($subDef['name'])]);
                        })
                        ->first();

                    if ($subcategory !== null) {
                        if ($subcategory->trashed()) {
                            $subcategory->restore();
                        }

                        // Only update slug if not colliding with another record
                        $slugTaken = ServiceCategory::withTrashed()
                            ->where('slug', $subSlug)
                            ->where('id', '!=', $subcategory->id)
                            ->exists();

                        $subcategory->forceFill([
                            'parent_id' => $category->id,
                            'name' => $subDef['name'],
                            'slug' => $slugTaken ? $subcategory->slug : $subSlug,
                            'description' => $subDef['description'],
                            'sort_order' => $subIndex + 1,
                        ])->save();

                        $stats['subcategories_updated']++;
                    } else {
                        $subcategory = ServiceCategory::create([
                            'parent_id' => $category->id,
                            'name' => $subDef['name'],
                            'slug' => $subSlug,
                            'description' => $subDef['description'],
                            'icon_path' => null,
                            'sort_order' => $subIndex + 1,
                            'is_active' => $activateNew,
                        ]);

                        $stats['subcategories_created']++;
                    }

                    // Ensure a corresponding Skill record exists under the main category for Mistri skill matching
                    $skillSlug = Str::slug($catDef['slug'].'-'.$subDef['name']);
                    $skill = Skill::withTrashed()
                        ->where('slug', $skillSlug)
                        ->first();

                    if ($skill !== null) {
                        if ($skill->trashed()) {
                            $skill->restore();
                        }
                        $skill->forceFill([
                            'service_category_id' => $category->id,
                            'name' => $subDef['name'],
                            'description' => $subDef['description'],
                        ])->save();
                    } else {
                        Skill::create([
                            'service_category_id' => $category->id,
                            'name' => $subDef['name'],
                            'slug' => $skillSlug,
                            'description' => $subDef['description'],
                            'is_active' => true,
                        ]);
                    }

                    $stats['skills_synced']++;
                }
            }
        });

        return $stats;
    }

    /**
     * Idempotently ensure every official subcategory has at least one active, well-described
     * service with a valid local image, and every main category has accurate non-promissory FAQs.
     * Preserves existing service IDs, slugs, active states, and MistriServicePrice records.
     *
     * @return array{services_created: int, services_updated: int, faqs_created: int}
     */
    public function syncServicesAndFaqs(bool $activateNew = true): array
    {
        $stats = [
            'services_created' => 0,
            'services_updated' => 0,
            'faqs_created' => 0,
        ];

        DB::transaction(function () use ($activateNew, &$stats): void {
            foreach (self::definition() as $catDef) {
                $category = ServiceCategory::query()
                    ->whereNull('parent_id')
                    ->where('slug', $catDef['slug'])
                    ->first();

                if ($category === null) {
                    continue;
                }

                foreach ($catDef['subcategories'] as $subIndex => $subDef) {
                    $subcategory = ServiceCategory::query()
                        ->where('parent_id', $category->id)
                        ->whereRaw('LOWER(name) = ?', [strtolower($subDef['name'])])
                        ->first();

                    if ($subcategory === null) {
                        continue;
                    }

                    $detailedDescription = $this->buildDetailedServiceDescription($catDef['name'], $subDef['name'], $subDef['description']);

                    $existingService = Service::withTrashed()
                        ->where('category_id', $category->id)
                        ->where('subcategory_id', $subcategory->id)
                        ->orderBy('id')
                        ->first();

                    if ($existingService !== null) {
                        if ($existingService->trashed()) {
                            $existingService->restore();
                        }

                        $existingService->forceFill([
                            'short_description' => filled($existingService->short_description)
                                ? $existingService->short_description
                                : $subDef['description'],
                            'description' => strlen((string) $existingService->description) >= 120
                                ? $existingService->description
                                : $detailedDescription,
                            'image_path' => filled($existingService->image_path)
                                ? $existingService->image_path
                                : ($category->icon_path ?: $catDef['icon_path']),
                        ])->save();

                        $stats['services_updated']++;
                    } else {
                        $baseSlug = Str::slug($catDef['slug'].'-'.$subDef['name']);
                        $slug = Service::withTrashed()->where('slug', $baseSlug)->exists()
                            ? $baseSlug.'-service'
                            : $baseSlug;

                        Service::create([
                            'category_id' => $category->id,
                            'subcategory_id' => $subcategory->id,
                            'name' => $this->formatServiceName($subDef['name']),
                            'slug' => $slug,
                            'short_description' => $subDef['description'],
                            'description' => $detailedDescription,
                            'pricing_type' => 'inspection_based',
                            'base_price' => 0.00,
                            'inspection_fee' => 0.00,
                            'warranty_days' => 0,
                            'image_path' => $category->icon_path ?: $catDef['icon_path'],
                            'sort_order' => $subIndex + 1,
                            'is_featured' => false,
                            'is_active' => $activateNew,
                        ]);

                        $stats['services_created']++;
                    }
                }

                $faqDefinitions = [
                    [
                        'question' => "What does {$catDef['name']} include on Mistri Da?",
                        'answer' => "{$catDef['name']} covers {$catDef['description']} Exact work scope is confirmed with your selected Mistri at inspection or before starting the job.",
                    ],
                    [
                        'question' => "How is the price decided for {$catDef['name']}?",
                        'answer' => 'Each verified Mistri sets their own service price. You can compare Mistri-specific prices before booking, and any required spare parts or consumables are discussed separately before work begins.',
                    ],
                    [
                        'question' => 'Can I choose my preferred Mistri or cancel a booking?',
                        'answer' => 'Yes. You choose your preferred Mistri directly from the available list—Mistri Da does not silently reassign another provider. Eligible bookings can be cancelled before service start according to our Cancellation & Refund Policy.',
                    ],
                ];

                foreach ($faqDefinitions as $faqIndex => $faqDef) {
                    $exists = ServiceFaq::query()
                        ->where('service_category_id', $category->id)
                        ->whereNull('service_id')
                        ->where('question', $faqDef['question'])
                        ->exists();

                    if (! $exists) {
                        ServiceFaq::create([
                            'service_category_id' => $category->id,
                            'service_id' => null,
                            'question' => $faqDef['question'],
                            'answer' => $faqDef['answer'],
                            'sort_order' => $faqIndex + 1,
                            'is_active' => true,
                        ]);

                        $stats['faqs_created']++;
                    }
                }
            }
        });

        return $stats;
    }

    private function formatServiceName(string $subcategoryName): string
    {
        if (preg_match('/\b(Service|Servicing|Repair|Control|Moving|Driver|Cook|Care|Attendant|Refilling|Polish|Cleaning|Change|Uninstallation|Only)\b/i', $subcategoryName)) {
            return $subcategoryName;
        }

        return $subcategoryName.' Service';
    }

    private function buildDetailedServiceDescription(string $categoryName, string $subcategoryName, string $shortDescription): string
    {
        return implode("\n\n", [
            "{$subcategoryName} under {$categoryName}: {$shortDescription}",
            "What's Included: On-site assessment, standard labour for {$subcategoryName}, basic functional testing after work, and post-work workspace tidy-up.",
            "What's Not Included: Replacement spare parts, hardware, consumables, or civil/structural alterations unless agreed separately with your chosen Mistri.",
            'Service Requirements: Safe access to the work area and standard household utilities (such as electricity or water supply where required for testing).',
        ]);
    }

    public function run(): void
    {
        $this->syncCatalogue(false);
        $this->syncServicesAndFaqs(true);
    }
}
