<?php

declare(strict_types=1);

namespace Simplify\Hosting;

use App\Filament\Admin\Pages\Health;
use App\Models\Node;
use App\Models\Server;
use App\Models\User;
use Filament\Facades\Filament;
use Simplify\Core\Addons\Addon;
use Simplify\Core\Addons\Button;
use Simplify\Core\Filament\Admin\Pages\Settings as SimplifySettings;
use Simplify\Hosting\Filament\Admin\Pages\HostingSettings;
use Simplify\Hosting\Filament\Admin\Pages\Tickets as TicketsPage;
use Simplify\Hosting\Filament\App\Pages\MyTickets;
use Simplify\Hosting\Livewire\HostingSettingsForm;
use Simplify\Hosting\Services\Settings;
use Simplify\Hosting\Services\Tickets;

/**
 * How Hosting shows up inside Simplify. Only loaded when Simplify asks for its add-ons, so Hosting also works
 * without Simplify.
 */
final class HostingAddon extends Addon
{
    public function id(): string
    {
        return SimplifyHostingPlugin::ID;
    }

    public function name(): string
    {
        return 'Hosting';
    }

    public function description(): string
    {
        return __('simplify-hosting::hosting.description');
    }

    public function icon(): string
    {
        return 'tabler-receipt';
    }

    public function settingsUrl(): ?string
    {
        if (! HostingSettings::canAccess()) {
            return null;
        }
        if (HostingSettings::inSimplifySettings() && method_exists(SimplifySettings::class, 'addonUrl')) {
            return SimplifySettings::addonUrl($this->id());
        }

        return HostingSettings::getUrl(panel: 'admin');
    }

    /** Simplify settings › Add-ons shows this form (add-on API 8); older cores link to settingsUrl(). */
    public function settingsForm(): string
    {
        return HostingSettingsForm::class;
    }

    /**
     * Where Hosting is in Simplify's admin menu, by what someone looks for (add-on API 19). Tickets is the page with the
     * tickets, for everyone who handles them; its settings open from there. Until tickets are on, the line opens them.
     *
     * @return list<array{group?: string, key: string, label: string, part?: string, url?: string, under?: string}>
     */
    public function adminPages(): array
    {
        $tickets = ['group' => 'people', 'key' => 'tickets', 'label' => __('simplify-hosting::tickets.title_staff')];
        $desk = TicketsPage::shouldRegisterNavigation();
        if (! HostingSettings::canAccess()) {
            return $desk ? [[...$tickets, 'url' => TicketsPage::getUrl(panel: 'admin')]] : [];
        }

        return [
            // The gear on the page with the tickets.
            ['key' => 'ticket-settings', 'under' => 'page:tickets', 'label' => $tickets['label'], 'part' => 'tickets'],
            [...$tickets, ...($desk ? ['url' => TicketsPage::getUrl(panel: 'admin')] : ['part' => 'tickets'])],
            ['group' => 'connections', 'key' => 'billing', 'label' => __('simplify-hosting::hosting.billing_menu'), 'part' => 'customers'],
            ['group' => 'settings', 'key' => 'start', 'label' => '', 'part' => 'admins'],
        ];
    }

    public function serverLinks(Server $server): array
    {
        $url = Settings::billing($server);

        if ($url === null) {
            return [];
        }

        // A suspended server mostly means an open invoice: newer Simplify versions show a primary link on its card.
        return [$server->isSuspended()
            ? new Button(__('simplify-hosting::hosting.pay_invoice'), $url, 'tabler-receipt', true)
            : new Button(__('simplify-hosting::hosting.upgrade'), $url)];
    }

    public function customerLinks(User $user): array
    {
        // A link with an icon also goes into Simplify's account menu (Simplify 1.5.2+): only the client area, as in 0.7.0.
        $links = [];
        foreach (['client_area_url' => ['client_area_link', 'tabler-receipt'], 'order_url' => ['order_link', null]] as $key => [$label, $icon]) {
            if ($url = Settings::get($key)) {
                $links[] = new Button(__('simplify-hosting::hosting.'.$label), $url, $icon);
            }
        }

        return $links;
    }

    /**
     * My tickets in Simplify's account menu, while the hoster has tickets on (Simplify 1.5.5+, add-on API 4). Primary:
     * from API 19 it is the one line for help, and My tickets has the panel's support link too.
     */
    public function accountPages(User $user): array
    {
        return Tickets::enabled() ? [new Button(__('simplify-hosting::tickets.title_account'), MyTickets::getUrl(panel: 'app'), 'tabler-lifebuoy', HostingSettings::inSimplifyMenu())] : [];
    }

    /** Simplify's host mode, before Simplify had its Admin page (Simplify 1.5.5 and older). */
    public function hostModeDefault(): bool
    {
        return (bool) Settings::get('host_mode');
    }

    /**
     * Admins of a panel with more than one node start on the Admin page (Pelican's Health page) once per session, with
     * the host mode setting on (Simplify 1.5.6+, add-on API 5). After that the overview opens as usual.
     */
    public function startUrl(User $user): ?string
    {
        if (! $user->isAdmin() || ! Settings::get('host_mode') || session()->get('simplify-hosting.started') || Node::query()->count() < 2) {
            return null;
        }
        session()->put('simplify-hosting.started', true);

        // Pelican's own Health page, or the Admin page's start for an admin who may not open it.
        return Health::canAccess() ? Health::getUrl(panel: 'admin') : Filament::getPanel('admin')->getUrl();
    }

    /** In Simplify's setup (Simplify 1.3+, add-on API 3): the hoster's links and the host mode default. */
    public function setupFields(): array
    {
        return HostingSettingsForm::canAccess() ? HostingSettingsForm::sections() : [];
    }

    public function setupState(): array
    {
        return HostingSettingsForm::current();
    }

    public function saveSetup(array $state): void
    {
        if (HostingSettingsForm::canAccess()) {
            Settings::save($state);
        }
    }
}
