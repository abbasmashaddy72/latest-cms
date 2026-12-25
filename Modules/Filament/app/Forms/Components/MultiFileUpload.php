<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components;

use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\View;

/**
 * Wraps a multiple FileUpload field with the shared FilePond progress & collapsible list UI.
 */
final class MultiFileUpload
{
    /**
     * @param array<string, string> $labels
     * @param array<string, scalar|bool> $extraAttributes
     */
    public static function wrap(
        FileUpload $field,
        array $labels = [],
        ?string $progressLabel = null,
        ?string $submitHelp = null,
        array $extraAttributes = [],
    ): View {
        return View::make('filament-infrastructure::forms.components.multi-file-upload')
            ->viewData([
                'labels' => $labels,
                'progressLabel' => $progressLabel,
                'submitHelp' => $submitHelp,
                'extraAttributes' => $extraAttributes,
            ])
            ->schema([$field])
            ->columnSpanFull();
    }
}
