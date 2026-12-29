<?php

namespace BrendonPietro\AdminPanel;

use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Audit\AuditRegistry;
use BrendonPietro\AdminPanel\Dashboard\Widget;
use BrendonPietro\AdminPanel\Dashboard\WidgetRegistry;
use BrendonPietro\AdminPanel\Feedback\ToastManager;
use BrendonPietro\AdminPanel\Icons\IconRegistry;
use BrendonPietro\AdminPanel\Imports\Importer;
use BrendonPietro\AdminPanel\Imports\ImporterRegistry;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Entry point for apps to configure the panel at boot time.
 *
 * @see Facades\AdminPanel
 */
class AdminPanel
{
    /** @var array<int, Closure(Menu): mixed> */
    protected array $menuBuilders = [];

    protected ?Closure $mailSender = null;

    protected ?Closure $ownMenuPlacement = null;

    protected ?string $ownMenuSection = null;

    public function __construct(
        protected IconRegistry $icons,
        protected PermissionRegistry $permissions,
        protected AuditRegistry $audits,
        protected SettingsRegistry $settings,
    ) {}

    /**
     * Registers a sidebar menu builder:
     *
     *     AdminPanel::menu(fn (Menu $menu) => $menu->add(MenuItem::make('Orders')->route('orders.index')));
     *
     * @param  Closure(Menu): mixed  $builder
     */
    public function menu(Closure $builder): static
    {
        $this->menuBuilders[] = $builder;

        return $this;
    }

    /**
     * @return array<int, Closure(Menu): mixed>
     */
    public function menuBuilders(): array
    {
        return $this->menuBuilders;
    }

    /**
     * Puts the panel's own menu entries (users, roles, audit, security and
     * settings) where the app wants them, instead of the "Access" group and the
     * settings at the end. The callback gets the menu and the enabled entries by
     * name, each with its own permission:
     *
     *     AdminPanel::placeOwnMenuItems(fn (Menu $menu, array $items) => $menu->add(
     *         MenuGroup::make('menu.setup')->add(...array_values($items)),
     *     ), section: 'menu.setup');
     *
     * `section` (a translation key or text) is what their screens show in the trail.
     *
     * @param  Closure(Menu, array<string, MenuItem>): mixed  $place
     */
    public function placeOwnMenuItems(Closure $place, ?string $section = null): static
    {
        $this->ownMenuPlacement = $place;
        $this->ownMenuSection = $section;

        return $this;
    }

    public function ownMenuPlacement(): ?Closure
    {
        return $this->ownMenuPlacement;
    }

    public function ownMenuSection(): ?string
    {
        return $this->ownMenuSection;
    }

    /**
     * The breadcrumbs of one of the panel's own screens: under the app's section
     * when it placed the entries, else under `$default`, else as given.
     *
     * @param  array<int, mixed>  $crumbs
     * @return array<int, mixed>
     */
    public function trail(array $crumbs, ?string $default = null): array
    {
        $section = $this->ownMenuSection !== null ? __($this->ownMenuSection) : $default;

        return $section === null ? $crumbs : [$section, ...$crumbs];
    }

    /**
     * Declares permissions, grouped by module:
     *
     *     AdminPanel::permissions(fn (PermissionRegistry $permissions) => $permissions
     *         ->module('orders', 'orders.title')->crud()->action('export', 'orders.export'));
     *
     * Each action becomes a Gate ability ("orders.view", "orders.export") granted through roles.
     *
     * @param  Closure(PermissionRegistry): mixed  $builder
     */
    public function permissions(Closure $builder): static
    {
        $this->permissions->register($builder);

        return $this;
    }

    public function permissionRegistry(): PermissionRegistry
    {
        return $this->permissions;
    }

    /**
     * Writes an event of the app to the audit log:
     *
     *     AdminPanel::audit('order.confirmed', $order, ['total' => $order->total]);
     *
     * Name the event (and the fields of the model) with AdminPanel::auditing().
     *
     * @param  array<string, mixed>  $properties  Shown as field / value on the details screen.
     */
    public function audit(string $event, ?Model $subject = null, array $properties = []): ?AuditLog
    {
        return app(Auditor::class)->record($event, $subject, properties: $properties);
    }

    /**
     * Names models, fields and events on the audit screens:
     *
     *     AdminPanel::auditing(fn (AuditRegistry $audit) => $audit
     *         ->model(Order::class, 'orders.title')->field('total', 'orders.total', 'money'));
     *
     * @param  Closure(AuditRegistry): mixed  $builder
     */
    public function auditing(Closure $builder): static
    {
        $this->audits->register($builder);

        return $this;
    }

    public function auditRegistry(): AuditRegistry
    {
        return $this->audits;
    }

    /**
     * Runs the callback without writing to the audit log (seeders, imports…).
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function withoutAuditing(Closure $callback): mixed
    {
        return app(Auditor::class)->withoutAuditing($callback);
    }

    /**
     * Declares settings, in groups (one section of the settings screen each):
     *
     *     AdminPanel::settings(fn (SettingsRegistry $settings) => $settings
     *         ->group('store', 'settings.store', fn (SettingsGroup $group) => $group->text('whatsapp', 'settings.whatsapp')));
     *
     * Read them with settings('store.whatsapp').
     *
     * @param  Closure(SettingsRegistry): mixed  $builder
     */
    public function settings(Closure $builder): static
    {
        $this->settings->register($builder);

        return $this;
    }

    public function settingsRegistry(): SettingsRegistry
    {
        return $this->settings;
    }

    /**
     * Adds widgets to the panel home, shown in their order (then as declared)
     * to users with their permission:
     *
     *     AdminPanel::widgets([SalesThisMonth::class, SalesByMonth::class]);
     *
     * @param  class-string<Widget>|list<class-string<Widget>>  $widgets
     */
    public function widgets(string|array $widgets): static
    {
        app(WidgetRegistry::class)->add(...(array) $widgets);

        return $this;
    }

    public function widgetRegistry(): WidgetRegistry
    {
        return app(WidgetRegistry::class);
    }

    /**
     * Registers a spreadsheet importer; its screen is at
     * route('admin-panel.imports.show', $class::key()).
     *
     * @param  class-string<Importer>  $class
     */
    public function importer(string $class): static
    {
        app(ImporterRegistry::class)->register($class);

        // Declares the importer's permission ("products.import" adds "import" to the products module).
        return $this->permissions(function (PermissionRegistry $permissions) use ($class) {
            $permission = app($class)->permission();
            $module = $permissions->module(Str::contains($permission, '.') ? Str::beforeLast($permission, '.') : $permission);
            $action = Str::contains($permission, '.') ? Str::afterLast($permission, '.') : 'import';

            if (! $module->hasAction($action)) {
                $module->action($action);
            }
        });
    }

    /**
     * URL of an importer's screen (e.g. for a table header action).
     *
     * @param  class-string<Importer>|string  $importer  class or key
     */
    public function importUrl(string $importer): string
    {
        return route('admin-panel.imports.show', is_subclass_of($importer, Importer::class) ? $importer::key() : $importer);
    }

    /**
     * Registers a directory of SVG icons. Directories registered later win,
     * so an app can override package icons or add its own.
     */
    public function icons(string $directory): static
    {
        $this->icons->addDirectory($directory);

        return $this;
    }

    public function iconRegistry(): IconRegistry
    {
        return $this->icons;
    }

    /**
     * Flashes toasts for the next page: AdminPanel::toast()->success('Saved').
     */
    public function toast(): ToastManager
    {
        return app(ToastManager::class);
    }

    /**
     * The auth guard the panel signs users in with (admin-panel.auth.guard).
     */
    public function guard(): StatefulGuard
    {
        return Auth::guard(config('admin-panel.auth.guard'));
    }

    /**
     * The user signed in to the panel, if any.
     */
    public function user(): ?Authenticatable
    {
        return $this->guard()->user();
    }

    /**
     * Who the password e-mails come from, when it isn't mail.from: a closure that
     * returns an Address (or null), called when each e-mail is sent.
     *
     * @param  Closure(): ?Address  $sender
     */
    public function mailFrom(Closure $sender): static
    {
        $this->mailSender = $sender;

        return $this;
    }

    /**
     * @internal
     */
    public function addMailSender(MailMessage $message): MailMessage
    {
        $sender = $this->mailSender !== null ? ($this->mailSender)() : null;

        return $sender === null ? $message : $message->from($sender->address, $sender->name);
    }

    /**
     * Whether the signed-in user may open "My profile".
     */
    public function canEditProfile(): bool
    {
        $user = $this->user();

        return $user !== null && (! method_exists($user, 'canEditProfile') || $user->canEditProfile());
    }

    /**
     * Where users land after signing in: admin-panel.auth.home or the panel home.
     */
    public function homeUrl(): string
    {
        return url(config('admin-panel.auth.home') ?? config('admin-panel.path'));
    }

    /**
     * Whether users sign in with a username instead of their e-mail (admin-panel.auth.login).
     */
    public function signsInWithUsername(): bool
    {
        // Configs published before the option existed don't have the key.
        return match ($login = config('admin-panel.auth.login') ?? 'email') {
            'username' => true,
            'email' => false,
            default => throw new InvalidArgumentException('admin-panel.auth.login must be "email" or "username", not '.json_encode($login).'.'),
        };
    }

    /**
     * Whether users with a username may have no e-mail.
     */
    public function emailIsOptional(): bool
    {
        return $this->signsInWithUsername() && (bool) config('admin-panel.auth.email_optional');
    }

    /**
     * What the user types to sign in. In the "username" mode, users without a
     * username yet sign in with their e-mail.
     */
    public function loginName(?Authenticatable $user): ?string
    {
        $username = $this->signsInWithUsername() ? $user?->username : null;

        return $username ?? $user?->email;
    }

    public function twoFactorEnabled(): bool
    {
        return (bool) config('admin-panel.auth.two_factor.enabled');
    }

    public function twoFactorRequired(): bool
    {
        return $this->twoFactorEnabled() && (bool) config('admin-panel.auth.two_factor.required');
    }

    /**
     * Whether the user model supports two-factor authentication (uses the AdminPanelUser trait).
     */
    public function supportsTwoFactor(?Authenticatable $user): bool
    {
        return $user !== null && in_array(TwoFactorAuthenticatable::class, class_uses_recursive($user), true);
    }

    /**
     * Whether the user has confirmed a two-factor authenticator.
     */
    public function hasTwoFactor(?Authenticatable $user): bool
    {
        return $this->supportsTwoFactor($user)
            && $user->two_factor_secret !== null
            && $user->two_factor_confirmed_at !== null;
    }

    /**
     * Whether the user may sign in. Models without the AdminPanelUser trait
     * have no status: their users are always active.
     */
    public function isActive(?Authenticatable $user): bool
    {
        return $user !== null && (! method_exists($user, 'isActive') || $user->isActive());
    }
}
