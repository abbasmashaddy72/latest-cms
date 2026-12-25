<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Components\Forms;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Modules\CMS\Enums\HeroTypeEnum;
use Modules\CMS\Enums\TextAlignmentTypeEnum;
use Modules\CMS\Models\Collection;

use function Illuminate\Support\enum_value;

class HeroSectionForm
{
    public static function make(): Group
    {
        return Group::make()
            ->statePath('hero')
            ->columns(['md' => 2])
            ->schema([
                Fieldset::make('hero_details')
                    ->label(__('cms::labels.fieldsets.hero_details.title'))
                    ->schema([
                        Select::make('type')
                            ->label(__('cms::labels.type'))
                            ->options(HeroTypeEnum::class)
                            ->searchable(false)
                            ->default('image')
                            ->reactive()
                            ->required(fn (Get $get): bool => filled($get('collection_ids'))),
                        TextInput::make('video_url')
                            ->label(__('cms::labels.video_url'))
                            ->maxLength(2048)
                            ->hidden(fn (Get $get): bool => enum_value($get('type')) !== 'image_with_video')
                            ->required(),
                        Select::make('description_position')
                            ->label(__('cms::labels.description_position'))
                            ->options(TextAlignmentTypeEnum::class)
                            ->searchable(false)
                            ->default('right'),
                    ])
                    ->columns([
                        'default' => 1,
                        'md' => 2,
                        'xl' => 3,
                    ]),
                Fieldset::make('collections')
                    ->label(__('cms::labels.fieldsets.collections.title'))
                    ->schema([
                        Select::make('collection_ids')
                            ->label(__('cms::labels.collections'))
                            ->options(fn (): array => Collection::where('is_active', true)->pluck('name', 'id')->all())
                            ->multiple()
                            ->maxItems(5)
                            ->live()
                            ->nullable(),
                    ]),
            ])->columnSpanFull();
    }
}
