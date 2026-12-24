<?php

// Loads Simplify Hosting inside a real Pelican panel and opens its pages.
// Run from the panel folder after `php artisan p:plugin:install simplify-hosting`:
// php plugins/simplify-hosting/tests/panel/smoke.php
use App\Enums\ServerState;
use App\Filament\Server\Pages\Console;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\Concerns\InteractsWithAuthentication;
use Illuminate\Foundation\Testing\Concerns\InteractsWithSession;
use Illuminate\Foundation\Testing\Concerns\MakesHttpRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Simplify\Core\Addons\Addon;
use Simplify\Core\Filament\App\Pages\Overview;
use Simplify\Core\Overview\Listing;
use Simplify\Hosting\Filament\Admin\Pages\HostingSettings;
use Simplify\Hosting\Filament\Admin\Pages\Tickets as StaffTickets;
use Simplify\Hosting\Filament\App\Pages\MyTickets;
use Simplify\Hosting\Filament\Server\Pages\Support;
use Simplify\Hosting\HostingAddon;
use Simplify\Hosting\Livewire\HostingSettingsForm;
use Simplify\Hosting\Livewire\TicketDesk;
use Simplify\Hosting\Models\Ticket;
use Simplify\Hosting\Models\TicketAttachment;
use Simplify\Hosting\Models\TicketMessage;
use Simplify\Hosting\Notifications\TicketMail;
use Simplify\Hosting\Services\BillingSystems;
use Simplify\Hosting\Services\Settings;
use Simplify\Hosting\Services\Tickets;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;

define('LARAVEL_START', microtime(true));
require getcwd().'/vendor/autoload.php';

// Each step gets a fresh application, like a real request.
function boot(): Application
{
    $app = require getcwd().'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    // Laravel's console handler would print an uncaught error and still exit 0, which CI reads as a pass.
    set_exception_handler(function (Throwable $e): void {
        echo 'FAIL setup: '.get_class($e).': '.substr($e->getMessage(), 0, 400).' ('.basename($e->getFile()).':'.$e->getLine().")\n";
        exit(1);
    });
    Settings::flush();

    return $app;
}

$failed = false;
function step(string $what, callable $run): void
{
    global $failed;
    try {
        $run(boot());
        echo "PASS $what\n";
    } catch (Throwable $e) {
        $failed = true;
        echo "FAIL $what: ".get_class($e).': '.substr($e->getMessage(), 0, 400).' ('.basename($e->getFile()).':'.$e->getLine().")\n";
    }
}
function visit(User $user, string $url): TestResponse
{
    $client = new class(app())
    {
        use InteractsWithAuthentication, InteractsWithSession, MakesHttpRequests;

        public function __construct(public $app) {}
    };

    return $client->actingAs($user)->get($url);
}
// Simplify puts its page data in the HTML as escaped JSON (https:\\\/\\\/…): compare without the backslashes.
function shows(string $html, string $url): bool
{
    return str_contains(str_replace('\\', '', $html), $url);
}
function must(bool $ok, string $why): void
{
    if (! $ok) {
        throw new RuntimeException($why);
    }
}

boot();
// Pelican has no root_admin column: root admin is a role.
$admin = User::where('email', 'smoke-hosting@example.com')->first()
    ?? User::factory()->create(['email' => 'smoke-hosting@example.com']);
$admin->syncRoles(Role::getRootAdmin());
$customer = User::where('email', 'smoke-hosting-customer@example.com')->first()
    ?? User::factory()->create(['email' => 'smoke-hosting-customer@example.com']);

step('settings page renders for a root admin', function () use ($admin) {
    $url = HostingSettings::getUrl(panel: 'admin');
    $response = visit($admin, $url);
    must($response->getStatusCode() === 200, 'HTTP '.$response->getStatusCode().' at '.$url);
    // With Simplify the page never scrolls as a whole: the form takes the window's height and scrolls inside (1.0.2).
    must(str_contains($response->getContent(), '<div class="s-fit">'), 'the settings form is not marked s-fit');
    // Inside Simplify's settings the form sits in Simplify's own form: no <form> of its own, saved through the event.
    must(str_contains($response->getContent(), 'data-simplify-save="save"') && ! str_contains($response->getContent(), 'wire:submit="save"'), 'the settings form is not the shared component');
    // A browser must not fill a saved user name into a link field (Simplify settings › Add-ons also holds password fields).
    must(substr_count($response->getContent(), 'autocomplete="off"') >= 4, 'the link fields allow the browser to fill them in');
});
step('settings page is closed to other users', function () use ($customer) {
    must(visit($customer, HostingSettings::getUrl(panel: 'admin'))->getStatusCode() !== 200, 'a customer can open the settings');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    // Livewire's tester turns the abort in mount() into a 403 response instead of throwing it.
    try {
        Livewire::actingAs($customer)->test(HostingSettingsForm::class)->assertForbidden();
        $closed = true;
    } catch (HttpException $e) {
        $closed = $e->getStatusCode() === 403;
    }
    must($closed, 'the settings form opens for a customer');
});
step('the settings save from the page and reject a link that is not https', function () use ($admin) {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Livewire::actingAs($admin)->test(HostingSettingsForm::class)
        ->set('data.billing_url', 'https://billing.example.com/s/{uuid}')
        ->set('data.client_area_url', 'https://billing.example.com/clientarea')
        ->set('data.order_url', 'https://billing.example.com/store')
        ->set('data.host_mode', true)
        ->dispatch('simplify-hosting-settings-save')->assertHasNoErrors();
    Settings::flush();
    must(Settings::get('client_area_url') === 'https://billing.example.com/clientarea' && Settings::get('host_mode') === true, 'the settings were not saved');
    // HO-B2: the help of "Open in host mode" says what it does since Simplify has its Admin page: there, once per session.
    must(str_contains(__('simplify-hosting::hosting.host_mode_help'), "start on Simplify's Admin page (Health), once per session") && ! str_contains(__('simplify-hosting::hosting.host_mode_help'), 'until they choose'), 'the help of Open in host mode describes the old host mode');
    Livewire::actingAs($admin)->test(HostingSettingsForm::class)->set('data.order_url', 'http://plain.example.com')->call('save')->assertHasErrors(['data.order_url']);
});
step('picking a billing system fills in its links', function () use ($admin) {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Livewire::actingAs($admin)->test(HostingSettingsForm::class)
        ->set('data.billing_system', 'WHMCS')->set('data.billing_address', 'https://pay.example.com/')
        ->assertSet('data.billing_url', 'https://pay.example.com/upgrade.php?type=package&id={external_id}')
        ->assertSet('data.client_area_url', 'https://pay.example.com/clientarea.php')
        ->assertSet('data.order_url', 'https://pay.example.com/cart.php');
    must(BillingSystems::links('Paymenter', 'http://plain.example.com') === [] && BillingSystems::links('Other', 'https://a.example.com') === [], 'a link that is not https or an unknown system was filled in');
});
step('the add-on gives Simplify the billing link, the customer links and host mode', function () use ($customer) {
    if (! class_exists('Simplify\Core\Addons\Addon')) {
        require __DIR__.'/stubs/Addon.php';
    }
    $addon = app(HostingAddon::class);
    $server = new Server(['uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']);
    $server->uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    $links = $addon->serverLinks($server);
    must(($links[0]->url ?? null) === 'https://billing.example.com/s/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'the billing link is wrong: '.json_encode($links));
    must(! $links[0]->primary, 'a server that is not suspended gets a primary billing link');
    $server->status = ServerState::Suspended;
    $links = $addon->serverLinks($server);
    must($links[0]->label === 'Pay invoice' && $links[0]->primary && $links[0]->icon === 'tabler-receipt', 'a suspended server does not offer Pay invoice: '.json_encode($links));
    $urls = array_map(fn ($link) => $link->url, $addon->customerLinks($customer));
    must($urls === ['https://billing.example.com/clientarea', 'https://billing.example.com/store'], 'the customer links are wrong: '.json_encode($urls));
    $icons = array_map(fn ($link) => $link->icon, $addon->customerLinks($customer));
    must($icons === ['tabler-receipt', null], 'only the client area belongs in the account menu: '.json_encode($icons));
    must($addon->hostModeDefault() && $addon->id() === 'simplify-hosting' && $addon->description() !== '', 'the add-on is incomplete');
    must($addon->settingsForm() === HostingSettingsForm::class, 'the add-on gives no settings form for Simplify settings');
    // With a Simplify that shows add-on settings (API 8) the page leaves the menu; the settings link opens Hosting's section there.
    $inCore = defined(Addon::class.'::API') && constant(Addon::class.'::API') >= 8;
    must(HostingSettings::shouldRegisterNavigation() === ! $inCore, 'the settings page is '.($inCore ? 'still' : 'not').' in the menu');
    $tagged = array_map(fn ($a) => $a::class, iterator_to_array(app()->tagged('simplify.addons')));
    must(in_array(HostingAddon::class, $tagged, true), 'the add-on is not tagged');
});
step('a billing link with {external_id} is left out for a server without an external id (HO-B1)', function () {
    $saved = array_combine(Settings::FIELDS, array_map(fn ($key) => Settings::get($key), Settings::FIELDS));
    Settings::save([...$saved, 'billing_url' => 'https://pay.example.com/upgrade.php?type=package&id={external_id}']);
    try {
        $addon = app(HostingAddon::class);
        $server = new Server;
        $server->uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
        // Made in the panel itself, not by the billing system: a link ending in "id=" opens nothing useful there.
        must(Settings::billing($server) === null && $addon->serverLinks($server) === [], 'a server without an external id gets a broken billing link: '.json_encode(Settings::billing($server)));
        $server->external_id = '42';
        must(Settings::billing($server) === 'https://pay.example.com/upgrade.php?type=package&id=42', 'the external id is not filled in: '.json_encode(Settings::billing($server)));
    } finally {
        Settings::save($saved);
    }
});

step('Simplify\'s setup asks for the links and host mode and saves them', function () use ($admin, $customer) {
    $addon = app(HostingAddon::class);
    auth()->setUser($customer);
    must($addon->setupFields() === [], 'a customer gets the setup fields');
    auth()->setUser($admin);
    $state = $addon->setupState();
    must(count($addon->setupFields()) === 2 && $state['client_area_url'] === 'https://billing.example.com/clientarea', 'the setup fields or values are missing');
    $addon->saveSetup([...$state, 'order_url' => 'https://billing.example.com/order']);
    Settings::flush();
    must(Settings::get('order_url') === 'https://billing.example.com/order' && Settings::get('host_mode') === true, 'the setup answers were not saved');
    $addon->saveSetup($state);
    Settings::flush();
});
$simplify = class_exists('Simplify\Core\SimplifyPlugin');
$server = Server::where('owner_id', $customer->id)->first()
    ?? Server::factory()->create(['owner_id' => $customer->id, 'name' => 'Smoke hosting server']);
if (! $simplify) {
    step('the client area is in the account menu', function () use ($customer) {
        $url = Filament::getPanel('app')->getUrl();
        $response = visit($customer, $url);
        if ($response->isRedirect()) {
            $response = visit($customer, (string) $response->headers->get('Location'));
        }
        must(shows($response->getContent(), 'https://billing.example.com/clientarea'), 'the client area link is missing');
    });
    step('the console shows Upgrade this server to its owner', function () use ($customer, $server) {
        $url = Console::getUrl(panel: 'server', tenant: $server);
        $response = visit($customer, $url);
        must($response->getStatusCode() === 200, 'HTTP '.$response->getStatusCode().' at '.$url);
        must(shows($response->getContent(), 'https://billing.example.com/s/'.$server->uuid), 'the billing link is missing on the console');
    });
} else {
    // P08: a customer sees a greeting with the client area and order link, and Upgrade this server on their server page.
    step('with Simplify a customer gets the greeting links and Upgrade this server', function () use ($customer, $server) {
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $boot = Livewire::actingAs($customer)->test(Overview::class)->instance()->initial();
        $urls = array_column($boot['customer'], 'url');
        must(array_slice($urls, 0, 2) === ['https://billing.example.com/clientarea', 'https://billing.example.com/store'], 'the greeting links are wrong: '.json_encode($urls));
        // The server page's ⋯ menu.
        $links = array_column(Listing::one($customer, $server)['links'], 'url');
        must(in_array('https://billing.example.com/s/'.$server->uuid, $links, true), 'Upgrade this server is missing: '.json_encode($links));
        $response = visit($customer, Overview::getUrl(panel: 'app'));
        must($response->getStatusCode() === 200, 'HTTP '.$response->getStatusCode().' on the overview');
        must(shows($response->getContent(), 'https://billing.example.com/store'), 'the overview does not show the order link');
    });
    // W1-A: a suspended server's card offers its owner Pay invoice; admins see the card as before (Simplify 1.5.5+).
    step('with Simplify a suspended server offers its owner Pay invoice', function () use ($admin, $customer, $server) {
        $status = $server->status;
        $server->forceFill(['status' => ServerState::Suspended])->save();
        try {
            $links = Listing::one($customer, $server)['suspended'] ?? null;
            must(($links[0]['label'] ?? null) === 'Pay invoice' && $links[0]['url'] === 'https://billing.example.com/s/'.$server->uuid && $links[0]['primary'], 'the suspended card has no Pay invoice: '.json_encode($links));
            must(Listing::one($admin, $server)['suspended'] === [], 'an admin gets Pay invoice on the card');
        } finally {
            $server->forceFill(['status' => $status])->save();
        }
    });
    step('with Simplify an admin gets no greeting and starts in host mode', function () use ($admin) {
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $boot = Livewire::actingAs($admin)->test(Overview::class)->instance()->initial();
        // Simplify 1.5.6 and newer have no host mode of their own: an admin starts on the Admin page instead (below).
        must($boot['customer'] === [] && ($boot['host_mode_auto'] ?? true) === true, 'an admin gets the greeting or no host mode: '.json_encode([$boot['customer'], $boot['host_mode_auto'] ?? null]));
    });
}

// With add-on API 5 (Simplify 1.5.6+) an admin of a panel with more than one node starts on the Admin page once per session.
if ($simplify && defined('Simplify\Core\Addons\Addon::API') && Addon::API >= 5) {
    step('with Simplify an admin of a large panel starts on the Admin page once, a customer never', function () use ($admin, $customer) {
        if (Node::query()->count() < 2) {
            Node::factory()->create(['name' => 'Smoke hosting second node']);
        }
        Settings::save([...array_combine(Settings::FIELDS, array_map(Settings::get(...), Settings::FIELDS)), 'host_mode' => true]);
        $overview = Overview::getUrl(panel: 'app');
        $client = new class(app())
        {
            use InteractsWithAuthentication, InteractsWithSession, MakesHttpRequests;

            public function __construct(public $app) {}
        };
        $first = $client->actingAs($admin)->get($overview);
        $health = Filament::getPanel('admin')->getUrl();
        must($first->isRedirect() && str_starts_with((string) $first->headers->get('Location'), rtrim($health, '/')), 'an admin does not start on the Admin page: '.$first->getStatusCode().' '.$first->headers->get('Location'));
        // The same session: the browser sends its session cookie back.
        $session = $first->getCookie(config('session.cookie'))?->getValue();
        must($session !== null, 'the first visit has no session');
        $again = $client->actingAs($admin)->withCookie(config('session.cookie'), $session)->get($overview);
        must($again->getStatusCode() === 200, 'the overview keeps sending an admin to the Admin page: '.$again->getStatusCode().' '.$again->headers->get('Location'));
        must((new HostingAddon)->startUrl($customer) === null, 'a customer starts on the Admin page');
    });
}

// Tickets (Hosting 2.0): customers ask from their server or account menu, support answers in Admin.
$stranger = User::where('email', 'smoke-hosting-stranger@example.com')->first()
    ?? User::factory()->create(['email' => 'smoke-hosting-stranger@example.com']);
step('tickets are off until the hoster turns them on', function () use ($customer, $server) {
    Settings::save(['tickets' => false]);
    must(! Tickets::enabled() && visit($customer, Support::getUrl(panel: 'server', tenant: $server))->getStatusCode() !== 200, 'Support opens while tickets are off');
    must(visit($customer, MyTickets::getUrl(panel: 'app'))->getStatusCode() !== 200, 'My tickets opens while tickets are off');
    Settings::save(['tickets' => true, 'ticket_categories' => ['Technical problem', 'Billing, invoices'], 'tickets_without_server' => true]);
    Settings::flush();
    must(Tickets::enabled() && Settings::categories() === ['Technical problem', 'Billing invoices'], 'the categories are not kept as the hoster wrote them: '.json_encode(Settings::categories()));
    Settings::save(['ticket_categories' => 'Technical problem, Billing']);
});
step('a customer opens a ticket on their server and support hears of it', function () use ($admin, $customer, $server) {
    must(visit($customer, Support::getUrl(panel: 'server', tenant: $server))->getStatusCode() === 200, 'the Support page does not open for the owner');
    Filament::setCurrentPanel(Filament::getPanel('server'));
    $before = $admin->notifications()->count();
    $desk = Livewire::actingAs($customer)->test(TicketDesk::class, ['mode' => 'server', 'serverId' => $server->id])
        ->call('start')->set('subject', 'Smoke: server stops')->set('message', 'It stops after a minute.')
        ->set('category', 'Nope')->set('attachLog', false)->call('create')->assertHasErrors(['category']);
    $desk->set('category', 'Technical problem')->set('priority', 'urgent')->call('create')->assertHasErrors(['priority']);
    $desk->set('priority', 'high')->call('create')->assertHasNoErrors();
    $ticket = Ticket::query()->where('subject', 'Smoke: server stops')->latest('id')->first();
    must($ticket !== null && $ticket->server_id === $server->id && $ticket->status === Ticket::OPEN && $ticket->priority === 'high' && $ticket->category === 'Technical problem', 'the ticket was not saved: '.json_encode($ticket));
    must($admin->notifications()->count() > $before, 'a root admin got no notification of the new ticket');
});
step('nobody else sees a customer\'s ticket', function () use ($customer, $stranger) {
    $ticket = Ticket::query()->where('subject', 'Smoke: server stops')->latest('id')->firstOrFail();
    must(Tickets::customerSees($customer, $ticket) && ! Tickets::customerSees($stranger, $ticket), 'the ticket shows for the wrong people');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Livewire::actingAs($stranger)->test(TicketDesk::class, ['mode' => 'account'])->call('show', $ticket->id)->assertSet('ticket', null);
    try {
        Livewire::actingAs($stranger)->test(TicketDesk::class, ['mode' => 'staff'])->assertForbidden();
        $closed = true;
    } catch (HttpException $e) {
        $closed = $e->getStatusCode() === 403;
    }
    must($closed && visit($stranger, StaffTickets::getUrl(panel: 'admin'))->getStatusCode() !== 200, 'a customer opens Tickets in Admin');
});
step('support answers, keeps a note to itself, and the customer hears of the answer', function () use ($admin, $customer) {
    $ticket = Ticket::query()->where('subject', 'Smoke: server stops')->latest('id')->firstOrFail();
    must(visit($admin, StaffTickets::getUrl(['ticket' => $ticket->id], panel: 'admin'))->getStatusCode() === 200, 'Tickets in Admin does not open');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $before = $customer->notifications()->count();
    $desk = Livewire::actingAs($admin)->test(TicketDesk::class, ['mode' => 'staff'])->call('show', $ticket->id)
        ->set('internal', true)->set('reply', 'Smoke: Java version is wrong.')->call('send')->assertHasNoErrors()
        ->set('reply', 'Smoke: we switched it to Java 21.')->call('send')->assertHasNoErrors()
        ->set('side.priority', 'low')->set('side.assigned', (string) $admin->id);
    // HO-B4: status, priority and assignee wait for Save (P-38); before, a choice in the side panel was stored at once.
    must($ticket->refresh()->priority === 'high' && $ticket->assigned_to === null, 'the side panel stored a choice without Save: '.json_encode($ticket));
    $desk->call('saveSide')->assertHasNoErrors();
    $ticket->refresh();
    must($ticket->status === Ticket::ANSWERED && $ticket->customer_unread && $ticket->priority === 'low' && $ticket->assigned_to === $admin->id, 'the answer did not change the ticket: '.json_encode($ticket));
    must($customer->notifications()->count() === $before + 1, 'the customer got no notification, or one for the note');
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $html = Livewire::actingAs($customer)->test(TicketDesk::class, ['mode' => 'account'])->call('show', $ticket->id)->html();
    must(str_contains($html, 'Java 21') && ! str_contains($html, 'Java version is wrong'), 'the customer sees the internal note, or not the answer');
    must(! $ticket->refresh()->customer_unread, 'opening the ticket did not mark the answer read');
});
step('a screenshot goes with a ticket and only the right people download it', function () use ($admin, $customer, $stranger, $server) {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    // Livewire's upload testing needs a PHPUnit run: check the desk's file rules and open the ticket directly.
    // A real file on disk, so the type comes from its content and not from its name (a fake trusts the name).
    $upload = function (string $name, string $content): UploadedFile {
        $disk = Storage::disk('local');
        $disk->put($temp = 'smoke/'.Str::random(20), $content);

        return new UploadedFile($disk->path($temp), $name, null, null, true);
    };
    $rules = (new ReflectionMethod(TicketDesk::class, 'fileRules'))->invoke(null, 'uploads');
    $fails = fn (array $files) => Validator::make(['uploads' => $files], $rules)->fails();
    must($fails([$upload('not-a-picture.png', 'plain text')]), 'a file that is not a picture is accepted');
    must($fails(array_fill(0, Tickets::FILES + 1, $upload('crash.png', $png))), 'more than '.Tickets::FILES.' files are accepted');
    must(! $fails([$upload('crash.png', $png)]), 'a screenshot is refused');
    Tickets::open($customer, $server, 'Smoke: screenshot', null, 'See the picture.', null, 'normal', [$upload('crash.png', $png)]);
    $ticket = Ticket::query()->where('subject', 'Smoke: screenshot')->latest('id')->firstOrFail();
    $file = TicketAttachment::query()->where('ticket_id', $ticket->id)->first();
    must($file !== null && $file->name === 'crash.png' && Storage::disk('local')->exists($file->path), 'the screenshot was not stored: '.json_encode($file));
    Filament::setCurrentPanel(Filament::getPanel('app'));
    // Livewire's download assertion needs a PHPUnit run: call the action on the component itself.
    $fetch = function (User $user, int $id): ?int {
        try {
            $response = Livewire::actingAs($user)->test(TicketDesk::class, ['mode' => 'account'])->instance()->download($id);

            return str_contains((string) $response->headers->get('Content-Disposition'), '.png') ? 200 : 500;
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    };
    must($fetch($customer, $file->id) === 200, 'the customer cannot download their screenshot');
    must($fetch($stranger, $file->id) === 404, 'another customer downloads the screenshot');
    // A screenshot with an internal note stays with support.
    Tickets::reply($ticket, $admin, 'Smoke: our own picture', true, true, [$upload('internal.png', $png)]);
    $note = TicketAttachment::query()->where('ticket_id', $ticket->id)->where('name', 'internal.png')->firstOrFail();
    must($fetch($customer, $note->id) === 404, 'the customer downloads a screenshot of an internal note');
});
step('tickets send emails, and a panel without working mail still saves the ticket', function () use ($admin, $customer) {
    Notifications::fake();
    $ticket = Tickets::open($customer, null, 'Smoke: email', null, 'Does email work?');
    Notifications::assertSentTo($admin, TicketMail::class, fn (TicketMail $mail) => $mail->ticket->is($ticket) && str_contains($mail->toMail($admin)->subject, '[Ticket #'.$ticket->id.']'));
    Tickets::reply($ticket, $admin, 'Smoke: internal', true, true);
    Notifications::assertNotSentTo($customer, TicketMail::class);
    Tickets::reply($ticket, $admin, 'Smoke: yes', true);
    Notifications::assertSentTo($customer, TicketMail::class);
    // HO-B3: the text is the writer's own. The email shows it as typed: never a link or a picture of the writer's making.
    $typed = 'See ![pixel](https://evil.example/p.png) and [reset your password](https://evil.example/login) *now* <b>x</b> & 1. done';
    $mail = (new TicketMail($ticket, 'Smoke headline', "  $typed\n# second line  ", 'https://panel.example/ticket'))->toMail($admin);
    $html = (string) $mail->render();
    must(! str_contains($html, 'src="https://evil.example') && ! str_contains($html, 'href="https://evil.example'), 'the writer\'s text makes a picture or a link in the email');
    must(str_contains(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5), $typed.' # second line'), 'the email does not show the text as it was typed');
    $plain = (string) app(Markdown::class)->renderText('notifications::email', $mail->data());
    must(str_contains($plain, $typed.' # second line'), 'the plain-text part of the email does not show the text as it was typed');
    Settings::save(['tickets_email' => false]);
    Settings::flush();
    $quiet = Tickets::open($customer, null, 'Smoke: no email', null, 'Quiet please.');
    Notifications::assertNotSentTo($admin, TicketMail::class, fn (TicketMail $mail) => $mail->ticket->is($quiet));
    Settings::save(['tickets_email' => true]);
});
step('a panel without working mail still saves the ticket', function () use ($customer) {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 9, 'mail.mailers.smtp.timeout' => 2]);
    $ticket = Tickets::open($customer, null, 'Smoke: broken mail', null, 'The mail server is down.');
    must($ticket->exists && $ticket->messages()->count() === 1, 'a mail error lost the ticket');
});
// In a step of its own: a request to Admin earlier in the same process leaves Admin's render hooks behind.
step('My tickets opens from the account menu', function () use ($customer) {
    must(visit($customer, MyTickets::getUrl(panel: 'app'))->getStatusCode() === 200, 'My tickets does not open');
});
step('a role with Ticket › Handle handles tickets', function () use ($stranger) {
    if (! method_exists(Role::class, 'registerCustomPermissions')) {
        return;
    }
    must(array_key_exists('ticket', Role::getPermissionList()), 'Ticket › Handle is not among the role permissions');
    $role = Role::query()->firstOrCreate(['name' => 'Smoke support', 'guard_name' => 'web']);
    $role->syncPermissions([Permission::firstOrCreate(['name' => Tickets::PERMISSION, 'guard_name' => 'web'])]);
    $helper = User::where('email', 'smoke-hosting-support@example.com')->first()
        ?? User::factory()->create(['email' => 'smoke-hosting-support@example.com']);
    $helper->syncRoles([$role]);
    $helper = $helper->fresh();
    must(Tickets::canHandle($helper) && ! Tickets::canHandle($stranger), 'the support role does not decide who handles tickets');
    must(in_array($helper->id, Tickets::staffIds(), true), 'the support role is not told about tickets');
    must(visit($helper, StaffTickets::getUrl(panel: 'admin'))->getStatusCode() === 200, 'Tickets in Admin does not open for the support role');
});
step('a ticket of someone who left support tells everyone of support, and its side panel still saves (HO-B7)', function () use ($admin, $customer) {
    foreach (['no longer support', 'account removed'] as $case) {
        $left = User::factory()->create();
        $left->syncRoles(Role::getRootAdmin());
        $ticket = Tickets::open($customer, null, 'Smoke: '.$case, null, 'Hello');
        Tickets::assign($ticket, $left->id);
        $before = $admin->notifications()->count();
        Tickets::reply($ticket, $customer, 'Still there?', false);
        must($admin->notifications()->count() === $before, 'a ticket assigned to someone of support told others too');
        $case === 'account removed' ? $left->delete() : $left->syncRoles([]);
        Tickets::reply($ticket, $customer, 'Anyone?', false);
        must($admin->notifications()->count() === $before + 1, "nobody heard of the reply: $case");
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)->test(TicketDesk::class, ['mode' => 'staff'])->call('show', $ticket->id)
            ->set('side.priority', 'high')->call('saveSide')->assertHasNoErrors();
        must($ticket->refresh()->priority === 'high' && $ticket->assigned_to === null, "the side panel did not save: $case");
        TicketMessage::query()->where('ticket_id', $ticket->id)->delete();
        $ticket->delete();
    }
});
step('another add-on starts a ticket with its text filled in (Explain)', function () use ($customer, $server) {
    auth()->setUser($customer);
    $url = Tickets::draft($server, 'Smoke: explained error', 'Error: the port is in use');
    must($url === Support::getUrl(['new' => 1], panel: 'server', tenant: $server), 'the draft opens somewhere else: '.$url);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Livewire::actingAs($customer)->withQueryParams(['new' => 1])->test(TicketDesk::class, ['mode' => 'server', 'serverId' => $server->id])
        ->assertSet('subject', 'Smoke: explained error')->assertSet('log', 'Error: the port is in use');
    must(Tickets::takeDraft() === null, 'the draft is used more than once');
});
// Last: the customer of this step may not write again for ten minutes.
step('a customer writes at most ten messages in ten minutes, new tickets and replies together; support is not held back', function () use ($admin, $stranger) {
    $tooFast = 'You are sending messages very fast. Try again in a few minutes.';
    // On a panel where this smoke ran before (CI runs the previous release's smoke after this one): as an hour later.
    TicketMessage::query()->where('user_id', $stranger->id)->update(['created_at' => now()->subHour()]);
    $before = TicketMessage::query()->where('user_id', $stranger->id)->count();
    $written = fn (): int => TicketMessage::query()->where('user_id', $stranger->id)->count() - $before;
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $desk = Livewire::actingAs($stranger)->test(TicketDesk::class, ['mode' => 'account'])
        ->call('start')->set('subject', 'Smoke: fast')->set('message', 'Message 1')->set('category', 'Technical problem')->call('create')->assertHasNoErrors();
    $ticket = Ticket::query()->where('subject', 'Smoke: fast')->latest('id')->firstOrFail();
    for ($i = 2; $i <= 10; $i++) {
        $desk->set('reply', 'Message '.$i)->call('send')->assertHasNoErrors();
    }
    must($written() === 10, 'ten messages were not all saved: '.$written());
    // The eleventh, as a reply and as a new ticket: not saved, and the customer reads why.
    $desk->set('reply', 'Message 11')->call('send')->assertHasErrors(['reply']);
    must($desk->errors()->first('reply') === $tooFast, 'the reply says: '.$desk->errors()->first('reply'));
    $new = Livewire::actingAs($stranger)->test(TicketDesk::class, ['mode' => 'account'])
        ->call('start')->set('subject', 'Smoke: faster')->set('message', 'Message 11')->set('category', 'Technical problem')->call('create')->assertHasErrors(['message']);
    must($new->errors()->first('message') === $tooFast, 'the new ticket says: '.$new->errors()->first('message'));
    must($written() === 10 && Ticket::query()->where('subject', 'Smoke: faster')->doesntExist(), 'the eleventh message was saved: '.$written());
    // Support answers as often as it needs to.
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $support = Livewire::actingAs($admin)->test(TicketDesk::class, ['mode' => 'staff'])->call('show', $ticket->id);
    for ($i = 1; $i <= 11; $i++) {
        $support->set('reply', 'Answer '.$i)->call('send')->assertHasNoErrors();
    }
    must(TicketMessage::query()->where('ticket_id', $ticket->id)->where('staff', true)->count() === 11, 'support was held back');
    // Ten minutes after the first message there is room for one again.
    TicketMessage::query()->where('user_id', $stranger->id)->where('body', 'Message 1')->update(['created_at' => now()->subMinutes(11)]);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Livewire::actingAs($stranger)->test(TicketDesk::class, ['mode' => 'account'])->call('show', $ticket->id)
        ->set('reply', 'Message 11')->call('send')->assertHasNoErrors();
    must($written() === 11, 'the customer cannot write again after ten minutes: '.$written());
});
step('a subuser opens a ticket about a server they help with from My tickets (HO-B5)', function () use ($server, $stranger) {
    // Stable check 13-12: under My tickets a subuser only had "No server"; the server's own Support page worked.
    $helper = User::where('email', 'smoke-hosting-subuser@example.com')->first()
        ?? User::factory()->create(['email' => 'smoke-hosting-subuser@example.com']);
    Subuser::query()->firstOrCreate(['server_id' => $server->id, 'user_id' => $helper->id], ['permissions' => ['control.console']]);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $desk = Livewire::actingAs($helper)->test(TicketDesk::class, ['mode' => 'account'])->call('start');
    must(array_key_exists($server->id, $desk->instance()->servers()), 'a subuser does not see the server under My tickets');
    $desk->set('subject', 'Smoke: subuser')->set('message', 'Help with this server.')->set('category', 'Technical problem')->set('about', (string) $server->id)->call('create')->assertHasNoErrors();
    must(Ticket::query()->where('subject', 'Smoke: subuser')->value('server_id') === $server->id, 'the subuser\'s ticket is not about the server');
    // Last: actingAs() changes the user for every component after it, $desk too.
    must(! array_key_exists($server->id, Livewire::actingAs($stranger)->test(TicketDesk::class, ['mode' => 'account'])->instance()->servers()), 'someone without access sees the server');
});
step('Tickets is a page under Plugins for who handles them, and has a gear only without Simplify (V72)', function () use ($admin, $stranger) {
    auth()->login($admin);
    $pages = app(HostingAddon::class)->adminPages();
    $new = HostingSettings::coreApi() >= 20;
    must(array_column($pages, 'key') === ($new && StaffTickets::shouldRegisterNavigation() ? ['tickets'] : []), 'the pages are not there: '.json_encode($pages));
    must($pages === [] || $pages[0]['url'] === StaffTickets::getUrl(panel: 'admin'), 'Tickets opens another page');
    auth()->login($stranger);
    must(app(HostingAddon::class)->adminPages() === [], 'someone without rights gets Tickets');
    if (StaffTickets::shouldRegisterNavigation() || $new) {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::actingAs($admin)->test(StaffTickets::class);
        HostingSettings::inSimplifySettings() ? $page->assertActionHidden('settings') : $page->assertActionVisible('settings');
    }
});
step('the server menu says Tickets, the account menu My tickets', function () {
    must(Support::getNavigationLabel() === __('simplify-hosting::tickets.server_menu') && __('simplify-hosting::tickets.server_menu') === 'Tickets', 'the server menu item is still called '.Support::getNavigationLabel());
});

echo $failed ? "Some steps failed\n" : "All steps passed\n";
exit($failed ? 1 : 0);
