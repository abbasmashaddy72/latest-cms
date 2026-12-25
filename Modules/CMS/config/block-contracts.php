<?php

declare(strict_types=1);

$registry = json_decode(file_get_contents(__DIR__ . '/block-types.json'), true, 512, JSON_THROW_ON_ERROR);
$flags = ['title', 'description', 'button_text', 'url', 'image', 'multiple_images', 'message', 'numeric_data', 'icon', 'cart', 'download_button', 'data_source', 'items_per_row', 'text_alignment', 'slides', 'ratio'];

return array_map(static function (array $definition) use ($flags): array {
    $capabilities = array_merge($definition['fields'], $definition['options']);

    foreach ($flags as $flag) {
        $definition['has_' . $flag] = in_array($flag, $capabilities, true);
    }
    $definition['has_data_source'] = $definition['block_name'] !== 'form';
    $definition['is_blade'] = false;
    $definition['is_livewire'] = false;
    $definition['is_active'] = true;

    return $definition;
}, $registry);
