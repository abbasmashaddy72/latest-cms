<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components\RichContent;

use Filament\Forms\Components\RichEditor\EditorCommand;

class LegacyGridCommand
{
    /** @param array<string, mixed> $data */
    public static function make(array $data): EditorCommand
    {
        return EditorCommand::make('insertGridBuilder', arguments: [[
            'cols' => (int) $data['columns'],
            'type' => ($data['asymmetric'] ?? false) ? 'asymmetric' : 'responsive',
            'stackAt' => $data['stack_at'],
            'asymmetricLeft' => isset($data['asymmetric_left']) ? (int) $data['asymmetric_left'] : null,
            'asymmetricRight' => isset($data['asymmetric_right']) ? (int) $data['asymmetric_right'] : null,
        ]]);
    }
}
