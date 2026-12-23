<?php

declare(strict_types=1);

namespace Simplify\Hosting\Filament\App\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Simplify\Core\Support\PanelSettings;
use Simplify\Hosting\Filament\Admin\Pages\HostingSettings;
use Simplify\Hosting\Services\Tickets;

/** My tickets, from the account menu: every ticket of the customer and of their servers, also those without a server. */
final class MyTickets extends Page
{
    protected static ?string $slug = 'tickets';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'simplify-hosting::pages.my-tickets';

    public static function canAccess(): bool
    {
        return Tickets::enabled() && user() !== null;
    }

    public function getTitle(): string
    {
        return __('simplify-hosting::tickets.title_account');
    }

    /** The panel's own support link, which leaves Simplify's account menu for this page (HostingAddon::accountPages). */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('support')
                ->button()
                ->label(__('simplify-hosting::tickets.support'))
                ->icon('tabler-external-link')
                ->color('gray')
                ->visible(fn () => self::supportUrl() !== null)
                ->url(fn () => self::supportUrl(), shouldOpenInNewTab: true),
        ];
    }

    private static function supportUrl(): ?string
    {
        return HostingSettings::inSimplifyMenu() ? PanelSettings::supportUrl() : null;
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 404);
    }
}
