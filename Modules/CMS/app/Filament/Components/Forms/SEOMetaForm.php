<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Components\Forms;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Modules\CMS\Filament\Forms\Components\DraftUpload;

class SEOMetaForm
{
    public static function make(): Group
    {
        return Group::make()
            ->statePath('seoMeta')
            ->schema([
                Group::make([
                    TextInput::make('title')
                        ->label(__('cms::labels.title'))
                        ->maxLength(150),
                    Textarea::make('description')
                        ->label(__('cms::labels.description'))
                        ->rows(3)
                        ->maxLength(500),
                    TextInput::make('canonical_path')
                        ->label(__('cms::labels.canonical_path'))
                        ->maxLength(255)
                        ->regex('~^/(?!/)[a-zA-Z0-9/_-]*$~D')
                        ->helperText(__('cms::messages.canonical_path_helper_text')),
                    Toggle::make('indexable')
                        ->label(__('cms::labels.indexable'))
                        ->default(true),
                ]),
                DraftUpload::make('image_path')
                    ->label(__('cms::labels.website.image'))
                    ->image()
                    ->storeFiles(false)
                    ->maxSize(10240),
            ])
            ->columns(['md' => 2])
            ->columnSpanFull();
    }
}
