<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Settings\WebsiteSettings;

class CentralWebsiteSeeder extends Seeder
{
    public function run(): void
    {
        if (tenancy()->initialized) {
            return;
        }
        $settings = app(WebsiteSettings::class);
        $defaults = [];

        if ($settings->title === '') {
            $defaults['title'] = 'Insure360';
        }

        if ($settings->description === '') {
            $defaults['description'] = 'A clearer way to manage insurance, relationships and renewals.';
        }

        if ($settings->contact_url === '') {
            $defaults['contact_url'] = '/contact';
        }

        if ($settings->header_buttons === []) {
            $defaults['header_buttons'] = [['label' => __('cms::labels.website.admin_login'), 'url' => '/cadmin/login']];
        }

        if ($defaults) {
            $settings->fill($defaults)->save();
        }
        $form = FormDefinition::firstOrCreate(['slug' => 'contact'], [
            'name' => 'Talk to our team',
            'is_active' => true,
            'captcha' => true,
            'notification_method' => 'database',
            'fields' => [
                [
                    'name' => 'name',
                    'label' => 'Your name',
                    'type' => 'text',
                    'required' => true,
                    'max_length' => 150,
                ],
                [
                    'name' => 'email',
                    'label' => 'Email address',
                    'type' => 'email',
                    'required' => true,
                ],
                [
                    'name' => 'enquiry',
                    'label' => 'How can we help?',
                    'type' => 'textarea',
                    'required' => true,
                    'max_length' => 4000,
                ],
                [
                    'name' => 'consent',
                    'label' => 'I agree to be contacted about this enquiry.',
                    'type' => 'checkbox',
                    'required' => true,
                ],
            ],
        ]);
        $pages = [
            'home' => [
                'Insurance operations, thoughtfully connected.',
                [
                    [
                        'title' => 'Clarity at every step',
                        'block' => 'services',
                        'columns' => 3,
                        'items' => [
                            [
                                'title' => 'Motor insurance',
                                'description' => '<p>Keep vehicle cover, documents and renewal dates together. Review available options with a qualified advisor.</p>',
                                'icon' => 'ri-car-line',
                                'url' => '/services',
                                'button_text' => 'Explore motor',
                            ],
                            [
                                'title' => 'Health & life',
                                'description' => '<p>Understand policy benefits, exclusions and family protection needs before choosing cover.</p>',
                                'icon' => 'ri-heart-pulse-line',
                                'url' => '/services',
                                'button_text' => 'Explore protection',
                            ],
                            [
                                'title' => 'Business insurance',
                                'description' => '<p>Bring business risks, policy information and service requests into one clear workspace.</p>',
                                'icon' => 'ri-shield-check-line',
                                'url' => '/services',
                                'button_text' => 'Explore business',
                            ],
                        ],
                    ],
                    [
                        'title' => 'A better renewal conversation',
                        'block' => 'accordion',
                        'columns' => 1,
                        'items' => [
                            [
                                'title' => 'What should I prepare for a review?',
                                'description' => '<p>Bring your current policy schedule and any changes to your family, vehicle or business.</p>',
                            ],
                            [
                                'title' => 'Does the website provide a binding quotation?',
                                'description' => '<p>No. Quotations and cover depend on insurer terms, disclosures and underwriting. Contact your advisor for a documented recommendation.</p>',
                            ],
                        ],
                    ],
                ],
            ],
            'about' => [
                'Built around the people behind every policy.',
                [[
                    'title' => 'Our approach',
                    'block' => 'rich-text',
                    'columns' => 1,
                    'items' => [['description' => '<p>Insure360 connects policy information, customer relationships and everyday insurance operations. Our aim is straightforward: make important information easier to find and the next step easier to understand.</p><p>Technology supports informed conversations. Advice and recommendations remain the responsibility of appropriately qualified insurance professionals.</p>']],
                ]],
            ],
            'services' => [
                'Support for the cover that matters.',
                [[
                    'title' => 'Insurance services',
                    'block' => 'services',
                    'columns' => 3,
                    'items' => [
                        [
                            'title' => 'Policy organisation',
                            'description' => '<p>Maintain a clear record of policy schedules, supporting documents and important dates.</p>',
                            'icon' => 'ri-shield-check-line',
                            'url' => '/contact',
                        ],
                        [
                            'title' => 'Renewal support',
                            'description' => '<p>Plan a timely review of changing needs and discuss options before renewal.</p>',
                            'icon' => 'ri-customer-service-2-line',
                            'url' => '/contact',
                        ],
                        [
                            'title' => 'Relationship management',
                            'description' => '<p>Connect enquiries, follow-ups and service conversations across your team.</p>',
                            'icon' => 'ri-team-line',
                            'url' => '/contact',
                        ],
                    ],
                ]],
            ],
            'contact' => [
                'Let’s find the right next step.',
                [[
                    'title' => 'Send an enquiry',
                    'block' => 'form',
                    'form_id' => $form->id,
                    'columns' => 1,
                    'items' => [],
                ]],
            ],
            'privacy-policy' => [
                'Privacy Policy',
                [[
                    'title' => 'Your information',
                    'block' => 'rich-text',
                    'columns' => 1,
                    'items' => [['description' => '<p>Information submitted through this website is used to respond to enquiries and provide requested services. Submit only the information necessary for your enquiry; do not include passwords, payment card details or sensitive policy documents in public forms.</p><p>Access is restricted to authorised personnel. Contact the website operator to ask about access, correction, retention or deletion. The operator must publish its actual retention periods, legal basis and contact details before a public launch.</p>']],
                ]],
            ],
            'terms' => [
                'Terms of Use',
                [[
                    'title' => 'Using this website',
                    'block' => 'rich-text',
                    'columns' => 1,
                    'items' => [['description' => '<p>Website information is general and does not constitute a binding insurance quotation or personalised recommendation. Cover is subject to policy terms, exclusions, underwriting and insurer confirmation.</p><p>Do not misuse website services or submit false information. Contact the operator for applicable service terms and support. The operator must review these terms for its actual business and jurisdiction before launch.</p>']],
                ]],
            ],
        ];

        foreach ($pages as $slug => [$title, $sections]) {
            $page = Page::firstOrCreate(['slug' => $slug], [
                'title' => ['en' => $title],
                'status' => 'published',
                'is_front_page' => $slug === 'home',
                'has_comments' => false,
            ]);

            if (! $page->wasRecentlyCreated) {
                continue;
            }

            foreach ($sections as $order => $section) {
                $type = BlockType::where('block_name', $section['block'])->firstOrFail();
                $page->sections()->create([
                    'title' => ['en' => $section['title']],
                    'message' => ['en' => ''],
                    'is_active' => true,
                    'order' => $order + 1,
                    'background_type' => 'none',
                    'combination_type' => '1by1',
                    'blocks' => [[
                        'schema_version' => 1,
                        'block_type_id' => $type->id,
                        'data_source' => 'manual',
                        'items_per_row' => $section['columns'],
                        'form_id' => $section['form_id'] ?? 0,
                        'items' => $section['items'],
                    ]],
                ]);
            }
        }
        $menuOrder = 1;

        foreach ([
            'home' => ['Home', 'ri-home-4-line'],
            'about' => ['About', 'ri-team-line'],
            'services' => ['Services', 'ri-shield-check-line'],
            'contact' => ['Contact', 'ri-mail-line'],
        ] as $order => [$label, $icon]) {
            Menu::firstOrCreate([
                'type' => 'header',
                'order' => $menuOrder++,
                'parent_id' => null,
            ], [
                'url' => ['en' => $order === 'home' ? '/' : '/' . $order],
                'name' => ['en' => $label],
                'icon' => $icon,
                'is_active' => true,
                'is_external' => false,
            ]);
        }
        $menuOrder = 1;

        foreach ([
            'privacy-policy' => 'Privacy Policy',
            'terms' => 'Terms',
            'contact' => 'Contact',
        ] as $slug => $label) {
            Menu::firstOrCreate([
                'type' => 'footer_primary',
                'order' => $menuOrder++,
                'parent_id' => null,
            ], [
                'url' => ['en' => '/' . $slug],
                'name' => ['en' => $label],
                'is_active' => true,
                'is_external' => false,
            ]);
        }
    }
}
