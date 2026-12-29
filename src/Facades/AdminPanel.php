<?php

namespace BrendonPietro\AdminPanel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \BrendonPietro\AdminPanel\AdminPanel menu(\Closure $builder)
 * @method static array<int, \Closure> menuBuilders()
 * @method static \BrendonPietro\AdminPanel\AdminPanel placeOwnMenuItems(\Closure $place, ?string $section = null)
 * @method static \Closure|null ownMenuPlacement()
 * @method static string|null ownMenuSection()
 * @method static array<int, mixed> trail(array $crumbs, ?string $default = null)
 * @method static \BrendonPietro\AdminPanel\AdminPanel icons(string $directory)
 * @method static \BrendonPietro\AdminPanel\Icons\IconRegistry iconRegistry()
 * @method static \BrendonPietro\AdminPanel\Feedback\ToastManager toast()
 * @method static \BrendonPietro\AdminPanel\AdminPanel permissions(\Closure $builder)
 * @method static \BrendonPietro\AdminPanel\Access\PermissionRegistry permissionRegistry()
 * @method static \BrendonPietro\AdminPanel\Models\AuditLog|null audit(string $event, \Illuminate\Database\Eloquent\Model|null $subject = null, array $properties = [])
 * @method static \BrendonPietro\AdminPanel\AdminPanel auditing(\Closure $builder)
 * @method static \BrendonPietro\AdminPanel\Audit\AuditRegistry auditRegistry()
 * @method static mixed withoutAuditing(\Closure $callback)
 * @method static \BrendonPietro\AdminPanel\AdminPanel settings(\Closure $builder)
 * @method static \BrendonPietro\AdminPanel\Settings\SettingsRegistry settingsRegistry()
 * @method static \BrendonPietro\AdminPanel\AdminPanel importer(string $class)
 * @method static string importUrl(string $importer)
 * @method static \BrendonPietro\AdminPanel\AdminPanel widgets(string|array $widgets)
 * @method static \BrendonPietro\AdminPanel\Dashboard\WidgetRegistry widgetRegistry()
 * @method static \Illuminate\Contracts\Auth\StatefulGuard guard()
 * @method static \Illuminate\Contracts\Auth\Authenticatable|null user()
 * @method static \BrendonPietro\AdminPanel\AdminPanel mailFrom(\Closure $sender)
 * @method static \Illuminate\Notifications\Messages\MailMessage addMailSender(\Illuminate\Notifications\Messages\MailMessage $message)
 * @method static string homeUrl()
 * @method static bool signsInWithUsername()
 * @method static bool emailIsOptional()
 * @method static string|null loginName(\Illuminate\Contracts\Auth\Authenticatable|null $user)
 * @method static bool twoFactorEnabled()
 * @method static bool twoFactorRequired()
 * @method static bool supportsTwoFactor(\Illuminate\Contracts\Auth\Authenticatable|null $user)
 * @method static bool hasTwoFactor(\Illuminate\Contracts\Auth\Authenticatable|null $user)
 * @method static bool isActive(\Illuminate\Contracts\Auth\Authenticatable|null $user)
 *
 * @see \BrendonPietro\AdminPanel\AdminPanel
 */
class AdminPanel extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \BrendonPietro\AdminPanel\AdminPanel::class;
    }
}
