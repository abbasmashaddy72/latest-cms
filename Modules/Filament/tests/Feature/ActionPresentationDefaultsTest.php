<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Support\Enums\Width;
use Tests\TestCase;

class ActionPresentationDefaultsTest extends TestCase
{
    public function test_known_actions_share_icons_and_colors_across_all_three_filament_surfaces(): void
    {
        $page = Action::make('edit');
        $table = Action::make('view');
        $form = Action::make('delete');
        $builtIn = DeleteAction::make();

        self::assertSame('heroicon-o-pencil-square', $page->getIcon());
        self::assertSame('primary', $page->getColor());
        self::assertSame('heroicon-o-eye', $table->getIcon());
        self::assertSame('gray', $table->getColor());
        self::assertSame('heroicon-o-trash', $form->getIcon());
        self::assertSame('danger', $form->getColor());
        self::assertSame('heroicon-o-trash', $builtIn->getIcon());
        self::assertSame('danger', $builtIn->getColor());
    }

    public function test_global_defaults_leave_custom_actions_and_per_action_overrides_intact(): void
    {
        $custom = Action::make('send_custom_notification');

        self::assertNull($custom->getIcon());
        self::assertTrue($custom->isModalSlideOver());
        self::assertSame(Width::FourExtraLarge, $custom->getModalWidth());

        $compact = Action::make('send_notification_modal');
        self::assertFalse($compact->isModalSlideOver());
        self::assertSame(Width::Large, $compact->getModalWidth());

        $compactCamel = Action::make('sendNotificationDialog');
        self::assertFalse($compactCamel->isModalSlideOver());
        self::assertSame(Width::Large, $compactCamel->getModalWidth());

        $delete = DeleteAction::make();
        self::assertFalse($delete->isModalSlideOver());
        self::assertSame(Width::Large, $delete->getModalWidth());

        $override = DeleteAction::make()
            ->color('warning')
            ->icon('heroicon-o-exclamation-triangle')
            ->slideOver(true)
            ->modalWidth(Width::SixExtraLarge);

        self::assertSame('warning', $override->getColor());
        self::assertSame('heroicon-o-exclamation-triangle', $override->getIcon());
        self::assertTrue($override->isModalSlideOver());
        self::assertSame(Width::SixExtraLarge, $override->getModalWidth());
    }
}
