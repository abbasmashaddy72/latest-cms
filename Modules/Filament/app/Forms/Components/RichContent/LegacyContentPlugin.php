<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components\RichContent;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Facades\Vite;
use Tiptap\Core\Extension;

class LegacyContentPlugin implements RichContentPlugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    /** @return array<Extension> */
    public function getTipTapPhpExtensions(): array
    {
        return [
            new Legacy\CheckedList,
            new Legacy\Grid,
            new Legacy\GridColumn,
            new Legacy\GridBuilder,
            new Legacy\GridBuilderColumn,
            new Legacy\YouTube,
            new Legacy\Vimeo,
            new Legacy\Video,
        ];
    }

    /** @return array<string> */
    public function getTipTapJsExtensions(): array
    {
        return [Vite::asset('Modules/Filament/resources/js/rich-editor/index.js')];
    }

    /** @return array<RichEditorTool> */
    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('checkedList')
                ->label(__('Checked list'))
                ->icon('heroicon-o-list-bullet')
                ->jsHandler('$getEditor()?.chain().focus().toggleCheckedList().run()'),
            RichEditorTool::make('legacyGridBuilder')
                ->label(__('Grid builder'))
                ->icon('heroicon-o-squares-2x2')
                ->action(),
            RichEditorTool::make('oembed')
                ->label(__('Embed media'))
                ->icon('heroicon-o-video-camera')
                ->action(),
            RichEditorTool::make('source')
                ->label(__('HTML source'))
                ->icon('heroicon-o-code-bracket')
                ->action(),
        ];
    }

    /** @return array<Action> */
    public function getEditorActions(): array
    {
        return [
            Actions\GridBuilderAction::make(),
            Actions\OEmbedAction::make(),
            Action::make('source')
                ->label(__('HTML source'))
                ->fillForm(fn (RichEditor $component): array => ['html' => $component->getState()])
                ->schema([
                    Textarea::make('html')
                        ->label(__('HTML source'))
                        ->rows(18),
                ])
                ->action(function (array $data, array $arguments, RichEditor $component): void {
                    $component->runCommands([EditorCommand::make('setContent', arguments: [$data['html'] ?? ''])], editorSelection: $arguments['editorSelection'] ?? null);
                }),
        ];
    }
}
