<?php

namespace MPhpMaster\NovaSanadwaWhatsApp;

use Closure;

/** Runtime hooks: where settings, the site name and the user model come from. */
class WhatsApp
{
    protected static ?Closure $settingsResolver = null;

    protected static ?Closure $siteNameResolver = null;

    /** Values from your own settings store (e.g. a settings table) that override config('whatsapp'). */
    public static function resolveSettingsUsing(?Closure $resolver): void
    {
        static::$settingsResolver = $resolver;
    }

    public static function siteNameUsing(?Closure $resolver): void
    {
        static::$siteNameResolver = $resolver;
    }

    /** config('whatsapp') with non-empty runtime settings on top. */
    public static function config(): array
    {
        $merged = (array) config('whatsapp', []);
        $runtime = static::$settingsResolver ? (array) (call_user_func(static::$settingsResolver) ?? []) : [];
        foreach ($runtime as $key => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $merged[$key] = $value;
            }
        }
        $merged['driver'] = strtolower((string) ($merged['driver'] ?? 'log')) ?: 'log';

        return $merged;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return data_get(static::config(), $key, $default);
    }

    public static function siteName(): string
    {
        $name = static::$siteNameResolver ? call_user_func(static::$siteNameResolver) : null;

        return (string) ($name ?: static::get('site_name') ?: config('app.name'));
    }

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    public static function userModel(): string
    {
        return (string) config('whatsapp.user_model', 'App\\Models\\User');
    }

    public static function userPhoneColumn(): string
    {
        return (string) config('whatsapp.user_phone_column', 'phone');
    }

    /** Id of the user whose phone matches any spelling of $phone, or null. */
    public static function userIdForPhone(?string $phone): mixed
    {
        $model = static::userModel();
        if (! $phone || ! class_exists($model)) {
            return null;
        }
        try {
            return $model::query()->whereIn(static::userPhoneColumn(), Support\Phone::variants($phone))->value((new $model)->getKeyName());
        } catch (\Throwable) {
            return null;
        }
    }

    public static function table(string $key): string
    {
        return (string) config('whatsapp.tables.'.$key, [
            'logs' => 'whatsapp_logs',
            'conversations' => 'whatsapp_conversations',
            'contacts' => 'contacts',
            'webhook_deliveries' => 'whatsapp_webhook_deliveries',
        ][$key] ?? $key);
    }

    public static function timezone(): string
    {
        return (string) (config('whatsapp.timezone') ?: config('app.timezone', 'UTC'));
    }

    public static function permission(string $key): string
    {
        return (string) config('whatsapp.permissions.'.$key, 'whatsapp.'.$key);
    }

    /** Translation helper: whatsapp::whatsapp.<key>. */
    public static function trans(string $key, array $replace = []): mixed
    {
        return __('whatsapp::whatsapp.'.$key, $replace);
    }
}
