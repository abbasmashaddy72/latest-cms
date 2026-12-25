<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders\Demo;

use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\NewsletterSubscriber;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Services\BlockCatalog;
use Modules\Tenant\DemoData\DemoProvenance;
use Modules\Tenant\DemoData\DemoSeeder;
use Modules\Tenant\DemoData\DemoValues;

class WebsiteSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->call(CollectionsSeeder::class);
        $form = FormDefinition::query()
            ->firstOrCreate(['slug' => 'demo-enquiry-' . strtolower(DemoValues::prefix())], [
                'name' => 'Insurance Cover Enquiry',
                'is_active' => true,
                'captcha' => true,
                'notification_method' => 'database',
                'fields' => [
                    [
                        'name' => 'name',
                        'label' => 'Your name',
                        'type' => 'text',
                        'required' => true,
                    ],
                    [
                        'name' => 'email',
                        'label' => 'Email',
                        'type' => 'email',
                        'required' => true,
                    ],
                    [
                        'name' => 'message',
                        'label' => 'How can we help?',
                        'type' => 'textarea',
                        'required' => true,
                    ],
                ],
                'success_message' => 'Thank you. Your enquiry has been received.',
            ]);
        $definitions = app(BlockCatalog::class)->definitions();

        foreach (array_chunk($definitions, 12) as $pageIndex => $chunk) {
            $page = Page::withTrashed()
                ->firstOrCreate(['slug' => 'demo-cover-' . strtolower(DemoValues::prefix()) . '-' . ($pageIndex + 1)], [
                    'title' => ['en' => $pageIndex ? 'Insurance Services and Enquiries' : 'Insurance Cover for Every Stage'],
                    'status' => 'draft',
                    'is_front_page' => false,
                    'has_comments' => false,
                ]);

            if (! $page->wasRecentlyCreated && ! app(DemoProvenance::class)->owns($page)) {
                continue;
            }

            foreach ($chunk as $index => $definition) {
                $type = BlockType::query()
                    ->where('block_name', $definition['block_name'])
                    ->where('is_active', true)
                    ->first();

                if (! $type) {
                    continue;
                }
                $ids = Collection::query()
                    ->where('block_type_id', $type->id)
                    ->when(app(DemoProvenance::class)->active(), fn ($query) => $query->whereIn('id', DemoValues::ownedIds('collections')))
                    ->where(fn ($query) => $query->where('name', 'like', 'Insurance guide: %')->orWhere('name', 'like', 'Demo ' . DemoValues::prefix() . ' %'))
                    ->orderBy('id')
                    ->pluck('id')
                    ->all();
                $page->sections()->firstOrCreate(['title->en' => $definition['name']], [
                    'title' => ['en' => $definition['name']],
                    'message' => ['en' => $definition['description']],
                    'background_type' => 'none',
                    'combination_type' => '1by1',
                    'is_active' => true,
                    'order' => $index + 1,
                    'blocks' => [[
                        'schema_version' => 1,
                        'block_type_id' => $type->id,
                        'data_source' => 'collection',
                        'collection_ids' => $ids,
                        'items_per_row' => 3,
                        'form_id' => $type->block_name === 'form' ? $form->id : null,
                    ]],
                ]);
            }
            Menu::withTrashed()
                ->firstOrCreate(['url->en' => '/' . $page->slug, 'type' => 'header'], [
                    'name' => ['en' => $pageIndex ? 'Services and Enquiries' : 'Insurance Cover'],
                    'url' => ['en' => '/' . $page->slug],
                    'type' => 'header',
                    'is_active' => false,
                    'order' => 90 + $pageIndex,
                ]);
        }

        $this->seedEditorialContent();
    }

    private function seedEditorialContent(): void
    {
        $prefix = strtolower(DemoValues::prefix());
        $category = Category::withTrashed()
            ->firstOrCreate(['slug' => 'demo-insurance-journal-' . $prefix], [
                'title' => ['en' => 'Insurance Journal'],
                'description' => ['en' => 'Practical guides to choosing and renewing insurance cover.'],
                'message' => ['en' => 'Practical protection notes for Indian families and small businesses.'],
                'is_page' => false,
                'has_sections' => false,
                'has_comments' => false,
                'status' => 'draft',
            ]);

        if ($category->trashed() || ! app(DemoProvenance::class)->owns($category)) {
            return;
        }

        $post = Post::withTrashed()
            ->firstOrCreate(['slug' => 'demo-motor-cover-checklist-' . $prefix], [
                'category_id' => $category->getKey(),
                'title' => ['en' => 'A practical motor cover checklist'],
                'description' => ['en' => 'A checklist for reviewing motor cover before a policy renewal.'],
                'message' => ['en' => 'Review insured declared value, add-on cover, deductibles, and renewal dates before choosing a policy.'],
                'has_sections' => false,
                'has_comments' => true,
                'status' => 'draft',
            ]);

        if ($post->trashed() || ! app(DemoProvenance::class)->owns($post)) {
            return;
        }

        $post->seoMeta()->firstOrCreate([], [
            'title' => ['en' => 'Motor cover checklist | Insurance Journal'],
            'description' => ['en' => 'Review deductibles, add-ons and policy dates before renewing your motor cover.'],
            'indexable' => false,
            'canonical_path' => '/demo/motor-cover-checklist',
        ]);
        $post->comments()->firstOrCreate(['email' => 'demo.reader.' . $prefix . '@example.invalid'], [
            'name' => 'Maya Menon',
            'message' => 'Could you explain how the selected deductible affects a claim?',
            'approved' => false,
        ]);

        NewsletterSubscriber::withTrashed()
            ->firstOrCreate(['email' => 'demo.newsletter.' . $prefix . '@example.invalid'], [
                'name' => 'Rohan Desai',
                'is_active' => true,
                'subscription_date' => now()->subDays(12),
            ]);

        ReusableSection::withTrashed()
            ->firstOrCreate(['slug' => 'demo-renewal-reminder-' . $prefix], [
                'title' => ['en' => 'Renewal reminder'],
                'slot' => 'demo-renewal-reminder',
                'status' => 'draft',
            ]);
    }
}
