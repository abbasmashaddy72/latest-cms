<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

class ReferenceFixtures
{
    public function collections(string $block): array
    {
        $base = [
            'name' => 'CMS reference: ' . $block,
            'title' => 'Cover that fits your next chapter',
            'message' => 'Review your needs with an advisor before choosing a policy.',
            'description' => '<p>Compare available options, understand the exclusions and keep your policy documents in one place.</p>',
            'button_text' => 'Explore our services',
            'url' => '/cms-reference-blocks',
            'numeric_data' => '5',
            'icon' => 'ri-shield-check-line',
            'is_active' => true,
        ];

        if ($block === 'accordion') {
            $base['title'] = 'What should I prepare for a policy review?';
            $base['description'] = '<p>Bring your current policy schedule and a list of changes to your household, vehicle or business. An advisor can help you review the available options.</p>';
        } elseif ($block === 'custom.contact-card') {
            $base['title'] = 'Talk to the website team';
            $base['message'] = "Email: website@example.test\nOffice hours: Monday–Friday, 09:00–17:00";
            $base['url'] = 'mailto:website@example.test';
            $base['button_text'] = 'Email the team';
        } elseif ($block === 'custom.map') {
            $base['title'] = 'Find the reference office';
            $base['message'] = 'Use the map to plan a visit. This is a synthetic reference location.';
            $base['url'] = 'https://www.openstreetmap.org/export/embed.html?bbox=88.35%2C22.56%2C88.38%2C22.59&layer=mapnik';
        } elseif ($block === 'card.stats') {
            $base['title'] = 'Policy categories in one workspace';
            $base['numeric_data'] = '4';
        } elseif ($block === 'card.testimonial') {
            $base['title'] = 'Maya, reference customer';
            $base['message'] = 'Having our renewal dates and policy documents together made the review easier to prepare.';
        } elseif ($block === 'image-video') {
            $base['title'] = 'Try the reference video player';
            $base['message'] = 'This sample animation demonstrates the video block.';
            $base['url'] = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';
            $base['button_text'] = 'Load reference video';
        } elseif ($block === 'rich-text') {
            $base['description'] = '<h3>A clearer renewal review</h3><p>Start with what changed, review the existing cover and confirm the next step with your advisor.</p><ul><li>Keep policy documents accessible.</li><li>Check dates and exclusions.</li><li>Ask questions before you commit.</li></ul>';
        }

        if (str_starts_with($block, 'tab.')) {
            return array_map(fn (string $name): array => [
                ...$base,
                'name' => $base['name'] . ': ' . $name,
                'title' => $name,
                'description' => '<p>Review your ' . strtolower($name) . ' needs, relevant dates and available cover with your advisor.</p>',
            ], ['Motor', 'Health', 'Business']);
        }

        return [$base];
    }

    public function matrix(): array
    {
        return [
            'headers' => ['clean', 'colored'],
            'footers' => ['regular', 'dual_tone'],
            'surfaces' => ['solid', 'glass'],
            'modes' => ['light', 'dark'],
            'widths' => [360, 768, 1440],
            'blocks' => array_column(app(BlockCatalog::class)->definitions(), 'block_name'),
        ];
    }
}
