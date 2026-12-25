<?php

declare(strict_types=1);

namespace Modules\Filament\Forms;

use Filament\Forms\Components\FileUpload;

class UploadHelp
{
    public static function maximumKiB(FileUpload $component, bool $protected = false): int
    {
        $limits = [10240, $component->getMaxSize() ?? 10240];
        $temporaryRules = config('livewire.temporary_file_upload.rules') ?? ['required', 'file', 'max:12288'];

        foreach (is_string($temporaryRules) ? explode('|', $temporaryRules) : (array) $temporaryRules as $rule) {
            if (is_string($rule) && preg_match('/^max:(\d+)$/', $rule, $matches)) {
                $limits[] = (int) $matches[1];
            }
        }

        if ($protected) {
            $limits[] = max(1, intdiv((int) config('security.upload_max_bytes', 10485760), 1024));
        }

        return max(1, min($limits));
    }

    public static function for(FileUpload $component, bool $protected = false, ?string $context = null): string
    {
        $names = [
            'image/jpeg' => __('filament-infrastructure::messages.upload.types.jpeg'),
            'image/jpg' => __('filament-infrastructure::messages.upload.types.jpeg'),
            'image/png' => __('filament-infrastructure::messages.upload.types.png'),
            'image/webp' => __('filament-infrastructure::messages.upload.types.webp'),
            'image/gif' => __('filament-infrastructure::messages.upload.types.gif'),
            'image/svg+xml' => __('filament-infrastructure::messages.upload.types.svg'),
            'image/bmp' => __('filament-infrastructure::messages.upload.types.bmp'),
            'image/x-icon' => __('filament-infrastructure::messages.upload.types.ico'),
            'image/vnd.microsoft.icon' => __('filament-infrastructure::messages.upload.types.ico'),
            'image/*' => __('filament-infrastructure::messages.upload.types.images'),
            'application/pdf' => __('filament-infrastructure::messages.upload.types.pdf'),
            'application/zip' => __('filament-infrastructure::messages.upload.types.zip'),
            'application/x-zip-compressed' => __('filament-infrastructure::messages.upload.types.zip'),
            'application/x-rar-compressed' => __('filament-infrastructure::messages.upload.types.rar'),
            'application/vnd.rar' => __('filament-infrastructure::messages.upload.types.rar'),
            'application/x-rar' => __('filament-infrastructure::messages.upload.types.rar'),
            'application/x-tar' => __('filament-infrastructure::messages.upload.types.tar'),
            'application/octet-stream' => __('filament-infrastructure::messages.upload.types.binary'),
            'application/vnd.ms-excel' => __('filament-infrastructure::messages.upload.types.xls'),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => __('filament-infrastructure::messages.upload.types.xlsx'),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.template' => __('filament-infrastructure::messages.upload.types.xltx'),
            'application/vnd.ms-excel.sheet.macroEnabled.12' => __('filament-infrastructure::messages.upload.types.xlsm'),
            'application/vnd.ms-excel.template.macroEnabled.12' => __('filament-infrastructure::messages.upload.types.xltm'),
            'application/msword' => __('filament-infrastructure::messages.upload.types.doc'),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => __('filament-infrastructure::messages.upload.types.docx'),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.template' => __('filament-infrastructure::messages.upload.types.dotx'),
            'text/plain' => __('filament-infrastructure::messages.upload.types.txt'),
        ];
        $types = array_values(array_unique(array_map(static fn (string $type): string => $names[$type] ?? $type, $component->getAcceptedFileTypes() ?? [])));
        $size = rtrim(rtrim(number_format(self::maximumKiB($component, $protected) / 1024, 3, '.', ''), '0'), '.');
        $text = $types === []
            ? __('filament-infrastructure::messages.upload.size_only', ['size' => $size])
            : __('filament-infrastructure::messages.upload.types_and_size', ['types' => implode(', ', $types), 'size' => $size]);

        if ($component->isMultiple() && $component->getMaxFiles() !== null) {
            $text .= ' ' . trans_choice('filament-infrastructure::messages.upload.max_files', $component->getMaxFiles(), ['count' => $component->getMaxFiles()]);
        }

        return $context === null ? $text : $context . ' ' . $text;
    }
}
