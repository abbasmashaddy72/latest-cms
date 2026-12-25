<?php

declare(strict_types=1);

namespace Modules\Filament\Actions;

use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ImportAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Modules\Filament\Support\MobileUi;
use WeakMap;

/**
 * Presentation conventions for Filament mountable actions.
 *
 * Lazy and record-dependent schemas are inspected only after Filament mounts
 * them. Registered identifiers stay stable as conditional fields change.
 */
final class ActionModalPresentation
{
    private const BUILT_IN_DIALOGS = [
        'delete',
        'deleteSelected',
        'restore',
        'restoreSelected',
        'forceDelete',
        'forceDeleteSelected',
        'detach',
        'detachSelected',
        'dissociate',
        'dissociateSelected',
    ];

    /** @var WeakMap<Schema, array<string, int|null>>|null */
    private static ?WeakMap $managedColumns = null;

    public static function configure(Action $action): void
    {
        $action->closeModalByClickingAway(false);

        if (self::isTransfer($action)) {
            return;
        }

        $action->slideOver(fn (): bool => self::shouldSlideOver($action))
            ->modalWidth(fn (): Width => match (true) {
                ($count = self::mountedFieldCount($action)) === null => self::isCompact($action->getName()) ? Width::Large : Width::FourExtraLarge,
                $count <= 2 => Width::Large,
                $count <= 5 => Width::TwoExtraLarge,
                default => Width::FourExtraLarge,
            });
    }

    /** Inspect only a schema Filament has already mounted; never execute an unmounted schema callback. */
    public static function mountedFieldCount(Action $action): ?int
    {
        $index = $action->getNestingIndex();
        $livewire = $action->getLivewire();

        if ($index === null || $livewire === null || ! method_exists($livewire, 'getCachedSchemas')) {
            return null;
        }

        $schema = $livewire->getCachedSchemas()['mountedActionSchema' . $index] ?? null;

        if (! $schema instanceof Schema) {
            return 0;
        }

        $count = self::countFields($schema);
        self::$managedColumns ??= new WeakMap;

        if (! $schema->hasCustomColumns() || (isset(self::$managedColumns[$schema]) && $schema->getColumns() === self::$managedColumns[$schema])) {
            $schema->columns(['default' => 1, 'lg' => $count <= 2 ? 1 : 2]);
            self::$managedColumns[$schema] = $schema->getColumns();
        }

        return $count;
    }

    public static function isDrawer(string $name): bool
    {
        return preg_match('/(?:Drawer|SlideOver|[_-](?:drawer|slide_over))$/', $name) === 1;
    }

    public static function isCompact(string $name): bool
    {
        return in_array($name, self::BUILT_IN_DIALOGS, true)
            || preg_match('/(?:^|[_-])(?:modal|dialog)(?:$|[_-])|(?:Modal|Dialog)$/', $name) === 1;
    }

    public static function baseName(string $name): string
    {
        $name = preg_replace('/(?:Modal|Dialog|Drawer|SlideOver|[_-](?:modal|dialog|drawer|slide_over))$/', '', $name) ?? $name;

        return $name;
    }

    private static function shouldSlideOver(Action $action): bool
    {
        if (MobileUi::deviceDefaultsEnabled(Filament::getCurrentPanel())
            && config('filament-infrastructure.mobile_ui.slide_over_modals', false)) {
            return ! $action->isConfirmationRequired();
        }

        return self::isDrawer($action->getName()) || (($count = self::mountedFieldCount($action)) === null
            ? ! self::isCompact($action->getName())
            : $count > 5);
    }

    private static function isTransfer(Action $action): bool
    {
        return $action instanceof ImportAction || $action instanceof ExportAction || $action instanceof ExportBulkAction;
    }

    private static function countFields(Schema $schema): int
    {
        $count = 0;

        foreach ($schema->getComponents(withActions: false) as $component) {
            if ($component instanceof Hidden || $component instanceof Placeholder) {
                continue;
            }

            if ($component instanceof Field && ($component->isDisabled() || (method_exists($component, 'isReadOnly') && $component->isReadOnly()))) {
                continue;
            }

            if ($component instanceof Repeater) {
                $child = $component->getChildSchema();

                if ($child !== null && $component->hasRelationship()) {
                    $child = $child->getClone()->model($component->getRelatedModel());
                }
                $children = array_filter([$child]);
            } else {
                $children = $component->getChildSchemas();
            }
            $nested = 0;

            foreach ($children as $child) {
                $nested += self::countFields($child);
            }

            $count += $component instanceof Field && $nested === 0 ? 1 : $nested;
        }

        return $count;
    }
}
