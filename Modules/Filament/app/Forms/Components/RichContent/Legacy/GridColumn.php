<?php

namespace Modules\Filament\Forms\Components\RichContent\Legacy;

use Tiptap\Core\Node;
use Tiptap\Utils\HTML;

class GridColumn extends Node
{
    public static $name = 'legacyGridColumn';

    public function addOptions(): array
    {
        return ['HTMLAttributes' => ['class' => 'filament-tiptap-grid__column']];
    }

    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'div',
                'getAttrs' => function ($DOMNode) {
                    return str_contains($DOMNode->getAttribute('class'), 'filament-tiptap-grid__column');
                },
            ],
        ];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        return [
            'div',
            HTML::mergeAttributes($this->options['HTMLAttributes'], $HTMLAttributes),
            0,
        ];
    }
}
