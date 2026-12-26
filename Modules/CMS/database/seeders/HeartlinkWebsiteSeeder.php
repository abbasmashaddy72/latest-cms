<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Base\Models\SettingAsset;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Services\DraftMedia;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Filament\Settings\LocalizationSettings;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Role;
use Spatie\Permission\Models\Permission;

class HeartlinkWebsiteSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(
            file_get_contents(__DIR__ . '/data/heartlink_data.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        // 1. Admin User + Super Admin Role (IAM)
        $superAdminName = (string) config('filament-shield.super_admin.name', 'super_admin');
        $role = Role::firstOrCreate([
            'name' => $superAdminName,
            'guard_name' => 'web',
        ]);
        $permissions = Permission::where('guard_name', 'web')->get();
        if ($permissions->isNotEmpty()) {
            $role->syncPermissions($permissions);
        }

        $admin = CentralUser::updateOrCreate(
            ['email' => 'heartlinkmarketing@gmail.com'],
            [
                'name' => 'Heartlink Admin',
                'password' => Hash::make('ShAtHeart0832#*'),
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );
        if (! $admin->hasRole($role)) {
            $admin->assignRole($role);
        }

        // 2. Platform & Website Settings + Brand Logos
        $assetsDir = __DIR__ . '/assets/heartlink';
        $attachImage = function ($model, string $collection, string $filename) use ($assetsDir): void {
            $path = $assetsDir . '/' . $filename;
            if (! is_file($path)) {
                return;
            }
            $model->clearMediaCollection($collection);
            $model->addMedia($path)
                ->preservingOriginal()
                ->toMediaCollection($collection, PrivateStorage::disk());
        };

        app(LocalizationSettings::class)->fill([
            'timezone' => 'Asia/Kolkata',
        ])->save();

        $branding = SettingAsset::branding(true);
        $attachImage($branding, 'light_logo', 'HLCC Logo.png');
        $attachImage($branding, 'dark_logo', 'HLCC W Logo.png');

        $draftMedia = app(DraftMedia::class);
        $logoUrl = null;
        if (is_file($assetsDir . '/HLCC Logo.png')) {
            $logoPath = $draftMedia->prefix() . '/hlcc-logo.png';
            Storage::disk(PrivateStorage::disk())->put($logoPath, file_get_contents($assetsDir . '/HLCC Logo.png'));
            $logoUrl = $logoPath;
        }
        $darkLogoUrl = null;
        if (is_file($assetsDir . '/HLCC W Logo.png')) {
            $darkLogoPath = $draftMedia->prefix() . '/hlcc-w-logo.png';
            Storage::disk(PrivateStorage::disk())->put($darkLogoPath, file_get_contents($assetsDir . '/HLCC W Logo.png'));
            $darkLogoUrl = $darkLogoPath;
        }

        $settings = app(WebsiteSettings::class);
        $settings->fill([
            'enabled' => true,
            'title' => 'Heartlink Cardiac Centre',
            'description' => 'Expert Cardiac Care You Can Trust — Interventional and non-interventional cardiology in Toli Chowki, Hyderabad.',
            'logo_url' => $logoUrl,
            'dark_logo_url' => $darkLogoUrl,
            'logo_sizing' => 'width_auto',
            'logo_height' => 44,
            'theme_preset' => 'cardiology',
            'surface' => 'glass',
            'background_type' => 'gradient',
            'background_preset' => 'crimson_pulse',
            'primary_color' => '#18256E',
            'accent_color' => '#9E0C0C',
            'secondary_color' => '#9E0C0C',
            'heading_font' => 'plus-jakarta-sans',
            'body_font' => 'dm-sans',
            'heading_weight' => 700,
            'body_weight' => 400,
            'body_size' => 16,
            'heading_size' => 54,
            'line_height' => 1.65,
            'animation_style' => 'fade_up',
            'animation_duration' => 350,
            'contact_url' => '/contact-us',
            'header_buttons' => [
                ['label' => 'Book An Appointment', 'url' => 'tel:+918988801222'],
            ],
            'seo_keywords' => 'Heartlink Cardiac Centre, Cardiology Hyderabad, Interventional Cardiologist Tolichowki, Angioplasty, Pacemaker',
            'footer_description' => 'Heartlink Cardiac Centre delivers advanced interventional cardiology, diagnostics, and compassionate preventive heart care in Hyderabad.',
            'footer_copyright' => '© 2026 Heartlink Cardiac Centre. All Rights Reserved.',
            'google_maps_url' => 'https://maps.google.com/?q=Heartlink+Cardiac+Centre+Tolichowki+Hyderabad',
            'contact_phone' => '+91-8988801222',
            'contact_email' => 'heartlinkcardiaccentre@gmail.com',
            'contact_address' => '8-1-523/262, Tolichowki Road, Sabza Colony, Brindavan Colony, Toli Chowki, Hyderabad, Telangana 500008, India',
            'map_provider' => 'openstreetmap',
            'location' => [
                'latitude' => 17.3984,
                'longitude' => 78.4148,
                'address' => '8-1-523/262, Tolichowki Road, Toli Chowki, Hyderabad, Telangana 500008, India',
            ],
            'social_links' => [
                ['label' => 'Facebook', 'url' => 'https://www.facebook.com/heartlinkcardiaccentre'],
                ['label' => 'Instagram', 'url' => 'https://www.instagram.com/heartlinkcardiaccentre'],
                ['label' => 'YouTube', 'url' => 'https://www.youtube.com/@heartlinkcardiaccentre'],
            ],
        ])->save();

        // 3. Block Types Lookup
        $blockId = fn (string $name): int => BlockType::where('block_name', $name)->firstOrFail()->id;

        // 4. DB-Driven Collections (Each Collection row is a reusable CMS item)
        $heroCol = Collection::updateOrCreate(
            ['name' => 'Hero: Expert Cardiac Care'],
            [
                'block_type_id' => $blockId('hero'),
                'title' => ['en' => 'Expert Cardiac Care You Can Trust'],
                'description' => ['en' => 'Comprehensive interventional and non-interventional cardiology in Toli Chowki, Hyderabad. Personalized, evidence-based heart care for every patient.'],
                'button_text' => ['en' => 'Book An Appointment'],
                'url' => ['en' => 'tel:+918988801222'],
                'order' => 1,
                'is_active' => true,
            ]
        );

        $serviceImages = [
            'pacemaker-icd-implantation' => 'Pacemaker.jpg',
            'primary-angioplasty-for-acute-mi' => 'Primary Angioplasty.jpg',
            'intravascular-imaging-ivus-oct' => 'IVUS OCT.jpg',
            'complex-coronary-interventions' => 'Complex Coronary.jpg',
            'mechanical-circulatory-support-systems' => 'Mechanical .jpg',
            'structural-heart-interventions' => 'Structural.jpg',
            'evar' => 'EVAR.jpg',
            'device-closures-for-congenital-heart-defects' => 'Device Closure.jpg',
        ];

        $serviceIds = [];
        foreach ($data['services'] as $i => $svc) {
            $col = Collection::updateOrCreate(
                ['name' => 'Service: ' . $svc['title']],
                [
                    'block_type_id' => $blockId('services'),
                    'title' => ['en' => $svc['title']],
                    'description' => ['en' => $svc['excerpt']],
                    'button_text' => ['en' => 'View More'],
                    'url' => ['en' => '/' . $svc['slug']],
                    'icon' => null,
                    'order' => $i + 1,
                    'is_active' => true,
                ]
            );
            if (isset($serviceImages[$svc['slug']])) {
                $attachImage($col, 'image', $serviceImages[$svc['slug']]);
            }
            $serviceIds[] = $col->id;
        }

        $doctorIds = [];
        foreach ([
            [
                'Dr. Shabbir Ali Shaik',
                'Non-interventional & Interventional Cardiologist',
                'MD, DM (NIMS), FNB – Interventional Cardiology, FESC, FSCAI, EAPCI Certified. Over 10 years of clinical excellence in complex coronary interventions, primary angioplasty, IVUS/OCT, and pacemaker implantation.',
                'ri-stethoscope-line',
                'Dr Shabbir Ali Shaik.jpg.jpeg',
                '/dr-shabbir-ali-shaik',
            ],
            [
                'Dr. Ateeq Ur Rehman',
                'Consultant Interventional Cardiologist',
                'MBBS, DNB (General Medicine), DrNB (Cardiology). Specializes in acute coronary care, diagnostic angiography, hypertension and lipid management, and minimally invasive cardiac interventions.',
                'ri-user-heart-line',
                'Dr Ateeq Ur Rahman.jpg.jpeg',
                '/dr-ateeq-ur-rehman',
            ],
        ] as $i => [$name, $role, $bio, $icon, $photo, $profileUrl]) {
            $col = Collection::updateOrCreate(
                ['name' => 'Doctor: ' . $name],
                [
                    'block_type_id' => $blockId('card.left'),
                    'title' => ['en' => $name],
                    'message' => ['en' => $role],
                    'description' => ['en' => $bio],
                    'button_text' => ['en' => 'View Profile'],
                    'url' => ['en' => $profileUrl],
                    'icon' => $icon,
                    'order' => $i + 1,
                    'is_active' => true,
                ]
            );
            $attachImage($col, 'image', $photo);
            $doctorIds[] = $col->id;
        }

        $statIds = [];
        foreach ([
            ['10+', 'Years of Experience', 'ri-award-line'],
            ['6K+', 'Happy & Healthy Clients', 'ri-user-smile-line'],
            ['10+', 'Services Provided', 'ri-heart-pulse-line'],
            ['99%', 'Satisfaction Rate', 'ri-shield-check-line'],
        ] as $i => [$val, $label, $icon]) {
            $col = Collection::updateOrCreate(
                ['name' => 'Stat: ' . $label],
                [
                    'block_type_id' => $blockId('card.stats'),
                    'title' => ['en' => $label],
                    'numeric_data' => $val,
                    'description' => ['en' => $label],
                    'icon' => $icon,
                    'order' => $i + 1,
                    'is_active' => true,
                ]
            );
            $statIds[] = $col->id;
        }

        $reviewIds = [];
        foreach ([
            ['Mohammed Imran', '★★★★★ Google Review', 'Dr. Shabbir Ali Shaik explained every step of my father\'s angiogram clearly and handled the procedure with great care. Very clean clinic and supportive staff in Tolichowki.'],
            ['Ayesha Fatima', '★★★★★ Google Review', 'Excellent cardiac consultation and timely ECG/Echo diagnostics. Dr. Ateeq Ur Rehman patiently listened to all our concerns and guided us with the right treatment plan.'],
            ['Srinivas Rao', '★★★★★ Google Review', 'One of the best heart care centres in Hyderabad. Minimal waiting time, transparent advice, and genuine follow-up care after my pacemaker checkup.'],
            ['Syed Kareemullah', '★★★★★ Google Review', 'We visited for chest discomfort and hypertension management. The doctors are very knowledgeable and reassuring. Highly recommended for heart patients.'],
            ['Neha Sharma', '★★★★★ Google Review', 'Professional staff, modern cardiac equipment, and clear guidance on lifestyle and medication. Truly a trustworthy cardiac centre.'],
        ] as $i => [$author, $badge, $text]) {
            $col = Collection::updateOrCreate(
                ['name' => 'Review: ' . $author],
                [
                    'block_type_id' => $blockId('card.testimonial'),
                    'title' => ['en' => $author],
                    'message' => ['en' => $text],
                    'description' => ['en' => $badge],
                    'order' => $i + 1,
                    'is_active' => true,
                ]
            );
            $reviewIds[] = $col->id;
        }

        // 5. Dynamic Form Definition (Contact Inquiry)
        $contactForm = FormDefinition::updateOrCreate(
            ['slug' => 'contact-inquiry'],
            [
                'name' => 'Send a Message',
                'is_active' => true,
                'captcha' => false,
                'notification_method' => 'database',
                'fields' => [
                    ['name' => 'name', 'label' => 'Full Name', 'type' => 'text', 'required' => true, 'max_length' => 150],
                    ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true],
                    ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'text', 'required' => false],
                    ['name' => 'subject', 'label' => 'Subject', 'type' => 'text', 'required' => false],
                    ['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'max_length' => 4000],
                ],
                'success_message' => 'Thank you for reaching out! Our cardiac care team will contact you shortly.',
            ]
        );

        // 6. Pages & DB Sections (Using CMS Sections + Blocks)
        $createPage = function (string $slug, string $title, bool $isFront, array $sections, string $metaDesc, ?array $heroData = null) {
            $page = Page::updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => ['en' => $title],
                    'status' => 'published',
                    'is_front_page' => $isFront,
                    'has_comments' => false,
                    'draft_payload' => null,
                ]
            );
            $page->sections()->delete();
            foreach ($sections as $order => $sec) {
                $page->sections()->create([
                    'title' => ['en' => $sec['title']],
                    'message' => ['en' => $sec['subtitle'] ?? ''],
                    'is_active' => true,
                    'order' => $order + 1,
                    'background_type' => 'none',
                    'combination_type' => '1by1',
                    'blocks' => [$sec['block']],
                ]);
            }
            if ($heroData !== null) {
                $page->hero()->updateOrCreate([], $heroData);
            }
            $page->seoMeta()->updateOrCreate([], [
                'title' => ['en' => $title . ' | Heartlink Cardiac Centre'],
                'description' => ['en' => $metaDesc],
                'indexable' => true,
            ]);
        };

        $createPage('home', 'Home', true, [
            [
                'title' => 'Our Medical Services',
                'subtitle' => 'Specialized interventional and diagnostic heart care at Heartlink Cardiac Centre.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('services'),
                    'data_source' => 'collection',
                    'collection_ids' => array_slice($serviceIds, 0, 6),
                    'items_per_row' => 3,
                ],
            ],
            [
                'title' => 'Meet Our Cardiac Specialists',
                'subtitle' => 'Trusted cardiology expertise combining precision with compassionate care.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.left'),
                    'data_source' => 'collection',
                    'collection_ids' => $doctorIds,
                    'items_per_row' => 2,
                ],
            ],
            [
                'title' => 'Trusted Cardiology Expertise',
                'subtitle' => 'Proven outcomes in Hyderabad.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.stats'),
                    'data_source' => 'collection',
                    'collection_ids' => $statIds,
                    'items_per_row' => 4,
                ],
            ],
            [
                'title' => 'Google Patient Reviews',
                'subtitle' => '4.9 ★ Rated by 128+ Patients on Google',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.testimonial'),
                    'data_source' => 'collection',
                    'collection_ids' => array_slice($reviewIds, 0, 3),
                    'items_per_row' => 3,
                ],
            ],
            [
                'title' => 'Book Your Consultation',
                'subtitle' => 'Reach out to Heartlink Cardiac Centre in Toli Chowki, Hyderabad.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('form'),
                    'data_source' => 'manual',
                    'form_id' => $contactForm->id,
                    'items_per_row' => 1,
                    'items' => [],
                ],
            ],
        ], 'Heartlink Cardiac Centre in Toli Chowki, Hyderabad offers advanced interventional cardiology, angioplasty, pacemaker implantation, and preventive heart care.', [
            'type' => 'image',
            'description_position' => 'right',
            'collection_ids' => [(string) $heroCol->id],
        ]);

        $createPage('about-us', 'About Us', false, [
            [
                'title' => 'Advanced Cardiology Care at Heartlink Cardiac Centre in Hyderabad',
                'subtitle' => 'Compassionate, evidence-based heart care.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('rich-text'),
                    'data_source' => 'manual',
                    'items_per_row' => 1,
                    'items' => [['description' => '<p>At Heartlink Cardiac Centre, we combine clinical excellence, modern interventional technology, and compassionate patient care to safeguard your heart health. Located in Toli Chowki, Hyderabad, our centre provides comprehensive diagnostics, emergency cardiac interventions, and long-term preventive cardiology.</p><h3>Our Vision</h3><p>To be a trusted cardiac care center delivering advanced, compassionate cardiology services that improve heart health and enhance quality of life.</p><h3>Our Mission</h3><p>To provide accurate diagnosis, advanced cardiac treatments, and personalized care while promoting preventive cardiology and long-term heart wellness.</p>']],
                ],
            ],
            [
                'title' => 'Clinic Statistics',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.stats'),
                    'data_source' => 'collection',
                    'collection_ids' => $statIds,
                    'items_per_row' => 4,
                ],
            ],
        ], 'Learn about Heartlink Cardiac Centre, our vision, mission, and experienced interventional cardiologists in Hyderabad.');

        $createPage('services', 'Services', false, [
            [
                'title' => 'Advanced Cardiology Treatments',
                'subtitle' => 'Comprehensive interventional and non-interventional procedures.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('services'),
                    'data_source' => 'collection',
                    'collection_ids' => $serviceIds,
                    'items_per_row' => 3,
                ],
            ],
        ], 'Explore advanced cardiology treatments including Pacemaker & ICD Implantation, Primary Angioplasty, IVUS/OCT, Complex Coronary Interventions, and EVAR.');

        $createPage('doctors', 'Doctors', false, [
            [
                'title' => 'Meet Our Cardiac Specialists',
                'subtitle' => 'Experienced interventional and clinical cardiologists in Hyderabad.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.left'),
                    'data_source' => 'collection',
                    'collection_ids' => $doctorIds,
                    'items_per_row' => 2,
                ],
            ],
        ], 'Meet Dr. Shabbir Ali Shaik and Dr. Ateeq Ur Rehman at Heartlink Cardiac Centre, Hyderabad.');

        $createPage('gallery', 'Gallery', false, [
            [
                'title' => 'Clinic & Diagnostic Facilities',
                'subtitle' => 'A glimpse into our cardiac care clinic in Toli Chowki, Hyderabad.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.icon'),
                    'data_source' => 'manual',
                    'items_per_row' => 3,
                    'items' => [
                        ['title' => 'Cardiac Consultation Suite', 'description' => 'Toli Chowki Clinic', 'icon' => 'ri-heart-pulse-line'],
                        ['title' => 'ECG & Echocardiography Lab', 'description' => 'Non-Invasive Diagnostics', 'icon' => 'ri-heart-pulse-line'],
                        ['title' => 'Interventional Cardiology Unit', 'description' => 'Advanced Heart Care', 'icon' => 'ri-heart-pulse-line'],
                    ],
                ],
            ],
        ], 'View photos and facilities at Heartlink Cardiac Centre in Toli Chowki, Hyderabad.');

        $createPage('contact-us', 'Contact Us', false, [
            [
                'title' => 'Send a Message',
                'subtitle' => 'Get in touch with our cardiac care team.',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('form'),
                    'data_source' => 'manual',
                    'form_id' => $contactForm->id,
                    'items_per_row' => 1,
                    'items' => [],
                ],
            ],
            [
                'title' => 'Get In Touch With Us',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('custom.contact-card'),
                    'data_source' => 'manual',
                    'items_per_row' => 3,
                    'items' => [
                        ['title' => 'Phone', 'message' => '+91-8988801222', 'description' => '+91-8988801222', 'icon' => 'ri-phone-line'],
                        ['title' => 'Email', 'message' => 'heartlinkcardiaccentre@gmail.com', 'description' => 'heartlinkcardiaccentre@gmail.com', 'icon' => 'ri-mail-line'],
                        ['title' => 'Address', 'message' => '8-1-523/262, Tolichowki Road, Toli Chowki, Hyderabad, Telangana 500008', 'description' => '8-1-523/262, Tolichowki Road, Toli Chowki, Hyderabad, Telangana 500008', 'icon' => 'ri-map-pin-line'],
                    ],
                ],
            ],
            [
                'title' => 'Visit Our Clinic',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('custom.map'),
                    'data_source' => 'manual',
                    'items_per_row' => 1,
                    'items' => [
                        ['title' => 'Heartlink Cardiac Centre, Toli Chowki', 'message' => '8-1-523/262, Tolichowki Road, Sabza Colony, Toli Chowki, Hyderabad, Telangana 500008', 'url' => 'https://maps.google.com/?q=17.3984,78.4148', 'button_text' => 'Open in Google Maps'],
                    ],
                ],
            ],
        ], 'Contact Heartlink Cardiac Centre at Toli Chowki, Hyderabad or call +91-8988801222.');

        // Service Detail Pages
        foreach ($data['services'] as $svc) {
            $createPage($svc['slug'], $svc['title'], false, [
                [
                    'title' => $svc['title'],
                    'block' => [
                        'schema_version' => 1,
                        'block_type_id' => $blockId('rich-text'),
                        'data_source' => 'manual',
                        'items_per_row' => 1,
                        'items' => [['description' => $svc['content']]],
                    ],
                ],
            ], $svc['excerpt'] ?: $svc['title']);
        }

        // 7. Doctor Detail Pages
        $createPage('dr-shabbir-ali-shaik', 'Dr. Shabbir Ali Shaik', false, [
            [
                'title' => 'Senior Consultant Interventional Cardiologist',
                'subtitle' => 'MD, DM (NIMS), FNB – Interventional Cardiology, FESC, FSCAI, EAPCI Certified',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.left'),
                    'data_source' => 'collection',
                    'collection_ids' => [$doctorIds[0]],
                    'items_per_row' => 1,
                ],
            ],
            [
                'title' => 'Clinical Expertise & Specializations',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.icon'),
                    'data_source' => 'manual',
                    'items_per_row' => 3,
                    'items' => [
                        ['title' => 'Complex Coronary Interventions', 'description' => 'CTO, bifurcation stenting, calcified lesions, and left main PCI with IVUS/OCT guidance.', 'icon' => 'ri-heart-pulse-line'],
                        ['title' => 'Pacemaker & Device Implantation', 'description' => 'Permanent pacemakers, ICDs, CRT-P/CRT-D, and leadless cardiac rhythm management.', 'icon' => 'ri-pulse-line'],
                        ['title' => 'Structural & Aortic Procedures', 'description' => 'TAVI/TAVR, ASD/VSD/PDA device closures, EVAR/TEVAR, and primary angioplasty for acute MI.', 'icon' => 'ri-hospital-line'],
                    ],
                ],
            ],
            [
                'title' => 'Consultation & Appointments',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('rich-text'),
                    'data_source' => 'manual',
                    'items_per_row' => 1,
                    'items' => [
                        ['html' => '<p>Dr. Shabbir Ali Shaik leads the interventional cardiology program at Heartlink Cardiac Centre in Toli Chowki, Hyderabad. With over a decade of clinical and academic experience, he combines precision catheter-based techniques with compassionate, evidence-based preventive heart care.</p><p><strong>Clinic Hours:</strong> Monday – Saturday, 10:00 AM – 8:00 PM &nbsp;|&nbsp; <strong>Appointments:</strong> +91-8988801222</p>'],
                    ],
                ],
            ],
        ], 'Consult Dr. Shabbir Ali Shaik, Senior Interventional Cardiologist at Heartlink Cardiac Centre, Toli Chowki, Hyderabad.');

        $createPage('dr-ateeq-ur-rehman', 'Dr. Ateeq Ur Rehman', false, [
            [
                'title' => 'Consultant Interventional Cardiologist',
                'subtitle' => 'MBBS, DNB (General Medicine), DrNB (Cardiology)',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.left'),
                    'data_source' => 'collection',
                    'collection_ids' => [$doctorIds[1]],
                    'items_per_row' => 1,
                ],
            ],
            [
                'title' => 'Areas of Clinical Focus',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('card.icon'),
                    'data_source' => 'manual',
                    'items_per_row' => 3,
                    'items' => [
                        ['title' => 'Acute Coronary Care', 'description' => 'Rapid diagnosis and emergency coronary angiography & primary angioplasty for heart attacks.', 'icon' => 'ri-heart-2-line'],
                        ['title' => 'Preventive & Lipid Cardiology', 'description' => 'Comprehensive management of hypertension, dyslipidemia, metabolic syndrome, and cardiac risk.', 'icon' => 'ri-stethoscope-line'],
                        ['title' => 'Non-Invasive Diagnostics', 'description' => '2D Echocardiography, TMT, Holter monitoring, and heart failure optimization clinics.', 'icon' => 'ri-file-list-3-line'],
                    ],
                ],
            ],
            [
                'title' => 'Consultation & Appointments',
                'block' => [
                    'schema_version' => 1,
                    'block_type_id' => $blockId('rich-text'),
                    'data_source' => 'manual',
                    'items_per_row' => 1,
                    'items' => [
                        ['html' => '<p>Dr. Ateeq Ur Rehman is dedicated to patient-centered cardiovascular care, guiding patients from early preventive screening and lifestyle modification through advanced coronary interventions and long-term recovery.</p><p><strong>Clinic Hours:</strong> Monday – Saturday, 10:00 AM – 8:00 PM &nbsp;|&nbsp; <strong>Appointments:</strong> +91-8988801222</p>'],
                    ],
                ],
            ],
        ], 'Consult Dr. Ateeq Ur Rehman, Consultant Interventional Cardiologist at Heartlink Cardiac Centre, Toli Chowki, Hyderabad.');

        // 7b. Dedicated Blogs Page (with mobile Instagram/Shorts Reels feed enabled)
        $blogsPage = Page::updateOrCreate(
            ['slug' => 'blogs'],
            [
                'title' => ['en' => 'Health & Cardiology Blogs'],
                'status' => 'published',
                'is_front_page' => false,
                'has_comments' => false,
                'has_reels' => true,
                'draft_payload' => null,
            ]
        );
        $blogsPage->sections()->delete();
        $blogsPage->seoMeta()->updateOrCreate([], [
            'title' => ['en' => 'Health & Cardiology Blogs | Heartlink Cardiac Centre'],
            'description' => ['en' => 'Latest heart health articles, cardiac care tips, and patient guides from Heartlink Cardiac Centre.'],
            'indexable' => true,
        ]);

        // 8. Categories & Blog Posts
        $defaultCategory = Category::updateOrCreate(
            ['slug' => 'cardiology'],
            ['title' => ['en' => 'Cardiology'], 'status' => 'published']
        );

        $blogImages = [
            'exercise-and-heart-health-how-physical-activity-supports-cardiovascular-wellness' => 'blogs/exercise-heart-health.jpg',
            'coronary-angiogram-what-to-expect-procedure-and-safety' => 'blogs/coronary-angiogram.jpg',
            'what-you-need-to-know-about-hypertension-causes-symptoms-and-management' => 'blogs/hypertension-care.jpg',
            'cholesterol-obesity-and-your-heart-the-hidden-threats' => 'blogs/cholesterol-metabolic-health.jpg',
            'how-obesity-leads-to-heart-failure-what-you-need-to-know' => 'blogs/heart-failure-care.jpg',
            'metabolic-syndrome-the-obesity-heart-disease-link-you-should-know' => 'blogs/metabolic-syndrome.jpg',
            'dyslipidemia-identifying-causes-symptoms-and-the-right-treatment-for-you' => 'blogs/dyslipidemia-lipid-care.jpg',
            'what-you-need-to-know-about-cardiac-arrest-causes-symptoms-and-how-to-prevent-it' => 'blogs/cardiac-arrest-emergency.jpg',
        ];

        foreach ($data['posts'] as $p) {
            $catName = $p['categories'][0] ?? 'Cardiology';
            $cat = Category::updateOrCreate(
                ['slug' => Str::slug($catName)],
                ['title' => ['en' => $catName], 'status' => 'published']
            );
            $post = Post::updateOrCreate(
                ['slug' => $p['slug']],
                [
                    'category_id' => $cat->id ?? $defaultCategory->id,
                    'title' => ['en' => $p['title']],
                    'message' => ['en' => $p['excerpt']],
                    'description' => ['en' => $p['content']],
                    'status' => 'published',
                    'has_comments' => false,
                ]
            );
            if (isset($blogImages[$p['slug']])) {
                $attachImage($post, 'image', $blogImages[$p['slug']]);
            }
            $post->seoMeta()->updateOrCreate([], [
                'title' => ['en' => $p['title'] . ' | Heartlink Cardiac Centre'],
                'description' => ['en' => Str::limit(strip_tags($p['excerpt']), 155)],
                'indexable' => true,
            ]);
        }

        // 8. Menus (Header & Footer)
        Menu::query()->delete();
        foreach ([
            ['/', 'Home', 'ri-home-4-line'],
            ['/about-us', 'About Us', 'ri-information-line'],
            ['/services', 'Services', 'ri-heart-pulse-line'],
            ['/doctors', 'Doctors', 'ri-stethoscope-line'],
            ['/gallery', 'Gallery', 'ri-image-line'],
            ['/blogs', 'Blogs', 'ri-article-line'],
            ['/contact-us', 'Contact Us', 'ri-mail-line'],
        ] as $i => [$url, $label, $icon]) {
            Menu::create([
                'type' => 'header',
                'order' => $i + 1,
                'parent_id' => null,
                'url' => ['en' => $url],
                'name' => ['en' => $label],
                'icon' => $icon,
                'is_active' => true,
                'is_external' => false,
            ]);
        }

        foreach (array_slice($data['services'], 0, 5) as $i => $svc) {
            Menu::create([
                'type' => 'footer_primary',
                'order' => $i + 1,
                'parent_id' => null,
                'url' => ['en' => '/' . $svc['slug']],
                'name' => ['en' => $svc['title']],
                'is_active' => true,
                'is_external' => false,
            ]);
        }

        foreach ([
            ['/about-us', 'About Us'],
            ['/doctors', 'Doctors'],
            ['/gallery', 'Gallery'],
            ['/blogs', 'Blogs'],
            ['/contact-us', 'Contact Us'],
        ] as $i => [$url, $label]) {
            Menu::create([
                'type' => 'footer_secondary',
                'order' => $i + 1,
                'parent_id' => null,
                'url' => ['en' => $url],
                'name' => ['en' => $label],
                'is_active' => true,
                'is_external' => false,
            ]);
        }
    }
}
