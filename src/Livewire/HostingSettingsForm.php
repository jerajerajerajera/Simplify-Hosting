<?php

declare(strict_types=1);

namespace Simplify\Hosting\Livewire;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Simplify\Hosting\Services\BillingSystems;
use Simplify\Hosting\Services\Settings;

/**
 * The hoster's links and the host mode default. Shown on Hosting's own settings page and, with Simplify, in
 * Simplify settings › Add-ons (Simplify's ADDONS.md, "Settings"). Root admins only.
 *
 * @property Schema $form
 */
final class HostingSettingsForm extends Component implements HasSchemas
{
    use InteractsWithForms;

    private const T = 'simplify-hosting::hosting.';

    /** The one part Simplify's admin menu asked for: customers, admins or tickets (HostingAddon::adminPages); null for all. */
    #[Locked]
    public ?string $part = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->form->fill(self::current());
    }

    public static function canAccess(): bool
    {
        return (bool) user()?->isRootAdmin();
    }

    /** @return array<string, mixed> the saved settings, by field name */
    public static function current(): array
    {
        return [...array_combine(Settings::FIELDS, array_map(Settings::get(...), Settings::FIELDS)), 'ticket_categories' => Settings::categories()];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components(match ($this->part) {
            'customers' => [self::sections()[0]],
            'admins' => [self::sections()[1]],
            'tickets' => [self::tickets()],
            default => [...self::sections(), self::tickets()],
        });
    }

    /**
     * The links for customers and the host mode default; also asked in Simplify's setup.
     *
     * @return list<Section>
     */
    public static function sections(): array
    {
        // autocomplete off: in Simplify settings › Add-ons another add-on's password field sits on the same page, and
        // a browser would fill the saved user name into the text field before it, which then fails as a link.
        $link = fn (string $key, string $placeholder, string $regex = Settings::LINK) => TextInput::make($key.'_url')->autocomplete(false)
            ->label(__(self::T.$key))->helperText(__(self::T.$key.'_help'))->placeholder($placeholder)->maxLength(255)->regex($regex);

        // Not saved: picking a billing system and its address fills in the three links below.
        $fill = function (Get $get, Set $set): void {
            foreach (BillingSystems::links($get('billing_system'), $get('billing_address')) as $key => $url) {
                $set($key, $url);
            }
        };

        return [
            Section::make(__(self::T.'customers'))->schema([
                Select::make('billing_system')->label(__(self::T.'billing_system'))->helperText(__(self::T.'billing_system_help'))
                    ->options(array_combine($names = array_keys(BillingSystems::LINKS), $names))->dehydrated(false)->live()->afterStateUpdated($fill),
                TextInput::make('billing_address')->autocomplete(false)->label(__(self::T.'billing_address'))->placeholder('https://billing.example.com')->maxLength(200)
                    ->regex(Settings::LINK)->dehydrated(false)->live(onBlur: true)->afterStateUpdated($fill),
                $link('billing', 'https://billing.example.com/clientarea.php?action=productdetails&id={external_id}', Settings::BILLING),
                $link('client_area', 'https://billing.example.com/clientarea.php'),
                $link('order', 'https://billing.example.com/store'),
            ]),
            Section::make(__(self::T.'admins'))->schema([
                Toggle::make('host_mode')->label(__(self::T.'host_mode'))->helperText(__(self::T.'host_mode_help')),
            ]),
        ];
    }

    /** Tickets: on or off, and what customers see when they open one. Not in Simplify's setup. */
    public static function tickets(): Section
    {
        $t = 'simplify-hosting::tickets.';

        return Section::make(__($t.'title_staff'))->description(__($t.'settings_help'))->schema([
            Toggle::make('tickets')->label(__($t.'setting_on'))->helperText(__($t.'setting_on_help')),
            Toggle::make('tickets_without_server')->label(__($t.'setting_without_server'))->helperText(__($t.'setting_without_server_help')),
            Toggle::make('tickets_auto_close')->label(__($t.'setting_auto_close')),
            Toggle::make('tickets_email')->label(__($t.'setting_email'))->helperText(__($t.'setting_email_help')),
            TagsInput::make('ticket_categories')->label(__($t.'setting_categories'))->helperText(__($t.'setting_categories_help'))
                ->placeholder(__($t.'setting_categories_placeholder'))->splitKeys(['Enter', ','])->reorderable(),
            Textarea::make('ticket_intro')->label(__($t.'setting_intro'))->helperText(__($t.'setting_intro_help'))
                ->placeholder(__($t.'new_help'))->maxLength(500)->rows(2),
            Text::make(__($t.'setting_push')),
        ]);
    }

    /** Saves the form; also called by Save in the page's title bar and by Simplify's Save for unsaved changes. */
    #[On('simplify-hosting-settings-save')]
    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        Settings::save($this->form->getState());
        Notification::make()->title(__(self::T.'saved'))->success()->send();
    }

    public function render(): View
    {
        return view('simplify-hosting::livewire.settings-form');
    }
}
