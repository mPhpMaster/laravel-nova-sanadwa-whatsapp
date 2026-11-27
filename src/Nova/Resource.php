<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova;

use Laravel\Nova\Resource as NovaResource;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** Shared bits of the package resources: translated labels, the menu group and the user resource. */
abstract class Resource extends NovaResource
{
    /** Key under whatsapp::whatsapp.resources ([plural, singular]). */
    protected static string $labelKey = '';

    public static function label()
    {
        return (string) __('whatsapp::whatsapp.resources.'.static::$labelKey.'.0');
    }

    public static function singularLabel()
    {
        return (string) __('whatsapp::whatsapp.resources.'.static::$labelKey.'.1');
    }

    public static function group()
    {
        return (string) (config('whatsapp.nova.group') ?: __('whatsapp::whatsapp.group'));
    }

    /** @return class-string<NovaResource> */
    protected static function userResource(): string
    {
        return (string) config('whatsapp.nova.user_resource', 'App\\Nova\\User');
    }

    protected static function t(string $key): string
    {
        return (string) WhatsApp::trans($key);
    }

    protected static function canSend($request): bool
    {
        return (bool) $request->user()?->can(WhatsApp::permission('send'));
    }
}
