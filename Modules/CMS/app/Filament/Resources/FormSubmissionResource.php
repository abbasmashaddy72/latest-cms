<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\CMS\Enums\FormSubmissionStatusEnum;
use Modules\CMS\Filament\Resources\FormSubmissionResource\Pages\ListSubmissions;
use Modules\CMS\Models\FormSubmission;
use Modules\Filament\Resources\AuthorizedResource;

class FormSubmissionResource extends AuthorizedResource
{
    protected static ?string $model = FormSubmission::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.website.submissions');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.website.submission');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.content_management');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')
                ->label(__('cms::labels.website.id'))
                ->sortable(),
            TextColumn::make('formDefinition.name')
                ->label(__('cms::labels.form'))
                ->searchable(),
            TextColumn::make('status')
                ->label(__('cms::labels.website.status'))
                ->badge()
                ->searchable(),
            TextColumn::make('created_at')
                ->label(__('cms::labels.website.created'))
                ->dateTime()
                ->sortable(),
        ])
            ->defaultSort('id', 'desc')
            ->filters([
                Filter::make('content')
                    ->label(__('cms::labels.website.search_content'))
                    ->schema([
                        TextInput::make('term')
                            ->label(__('cms::labels.website.search_content'))
                            ->maxLength(150),
                    ])
                    ->query(function ($query, array $data) {
                        foreach (FormSubmission::searchTokens([(string) ($data['term'] ?? '')]) as $hash) {
                            $query->whereJsonContains('search_hashes', $hash);
                        }

                        return $query;
                    }),
                SelectFilter::make('status')
                    ->label(__('cms::labels.website.status'))
                    ->options(FormSubmissionStatusEnum::options()),
                SelectFilter::make('form_definition_id')
                    ->label(__('cms::labels.form'))
                    ->relationship('formDefinition', 'name'),
            ])
            ->recordActions([
                ViewAction::make('read_modal')
                    ->label(__('cms::actions.website.view'))
                    ->icon('heroicon-o-eye')
                    ->authorize(fn ($record) => auth(tenancy()->initialized ? 'tenant' : 'web')->user()?->can('view', $record))
                    ->modalWidth(Width::FourExtraLarge)
                    ->schema([
                        Section::make(__('cms::labels.form'))
                            ->schema([
                                TextEntry::make('formDefinition.name')->label(__('cms::labels.form')),
                                TextEntry::make('status')
                                    ->label(__('cms::labels.website.status'))
                                    ->badge()
                                    ->formatStateUsing(fn (?string $state): ?string => FormSubmissionStatusEnum::tryFrom($state ?? '')?->getLabel() ?? $state),
                                TextEntry::make('created_at')
                                    ->label(__('cms::labels.website.created'))
                                    ->dateTime(),
                                KeyValueEntry::make('payload')
                                    ->hiddenLabel()
                                    ->state(fn (FormSubmission $record): array => collect($record->payload ?? [])
                                        ->map(fn ($value) => is_bool($value) ? ($value ? __('cms::labels.website.yes') : __('cms::labels.website.no')) : $value)
                                        ->all())
                                    ->columnSpanFull(),
                            ])
                            ->columns(['default' => 1, 'md' => 2]),
                    ])
                    ->modalSubmitAction(false),
                Action::make('status_modal')
                    ->label(__('cms::labels.website.status'))
                    ->schema([
                        Select::make('status')
                            ->label(__('cms::labels.website.status'))
                            ->options(FormSubmissionStatusEnum::options())
                            ->required(),
                    ])
                    ->authorize(fn ($record) => auth(tenancy()->initialized ? 'tenant' : 'web')->user()?->can('update', $record))
                    ->action(fn ($record, array $data) => $record->update($data)),
                Action::make('export')
                    ->label(__('cms::actions.website.export'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->authorize(fn ($record) => auth(tenancy()->initialized ? 'tenant' : 'web')->user()?->can('view', $record))
                    ->action(fn ($record) => response()->streamDownload(function () use ($record): void {
                        $file = fopen('php://output', 'w');
                        fputcsv($file, ['field', 'value']);

                        foreach ($record->payload as $key => $value) {
                            $value = is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value;
                            fputcsv($file, [$key, preg_match('/^[=+@\-\t\r]/', $value) ? "'" . $value : $value]);
                        }
                        fclose($file);
                    }, 'submission-' . $record->id . '.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store'])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSubmissions::route('/')];
    }
}
