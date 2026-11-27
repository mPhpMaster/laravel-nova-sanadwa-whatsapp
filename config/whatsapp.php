<?php

/*
 * mphpmaster/laravel-nova-sanadwa-whatsapp
 *
 * Every value can also come from your own settings store at runtime:
 *     WhatsApp::resolveSettingsUsing(fn () => setting('whatsapp'));
 * Non-empty keys returned there override the values below (driver, token, phone_number_id, templates, secret...).
 */
return [

    /*
    | log      : write messages to the Laravel log only (default, no external calls)
    | sanadwa  : SanadWA WhatsApp Business API (https://developers.sanadwa.com)
    | ultramsg : UltraMsg  POST {base_url}/{instance}/messages/chat
    | generic  : POST {base_url} with token, to, body (+ instance) for UltraMsg-like gateways
    */
    'driver' => env('WHATSAPP_DRIVER', 'log'),

    'token' => env('WHATSAPP_TOKEN'),           // SanadWA pk_live_... / UltraMsg token
    'base_url' => env('WHATSAPP_BASE_URL'),     // SanadWA: leave empty for https://api.sanadwa.com/v1
    'instance' => env('WHATSAPP_INSTANCE'),     // UltraMsg / generic
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'), // SanadWA sender
    'timeout' => (int) env('WHATSAPP_TIMEOUT', 15),

    /*
    | Approved templates (SanadWA / Meta). Keep the site name out of the fixed text and pass it as a value, so the
    | same templates can serve several sites on one account.
    |   message_template : used when free text is refused because the customer's 24h window is closed;
    |                      values: {{1}} site name, {{2}} the text
    |   image_template   : image header; values {{1}} site name, {{2}} caption
    |   otp_template     : authentication template; value {{1}} the code
    */
    'message_template' => env('WHATSAPP_MESSAGE_TEMPLATE'),
    'image_template' => env('WHATSAPP_IMAGE_TEMPLATE'),
    'otp_template' => env('WHATSAPP_OTP_TEMPLATE'),
    'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'ar'),

    /*
    | Per-event template names: notifications using the HasWhatsAppTemplate concern look up
    | templates.<name> here, so a name can be changed without code.
    */
    'templates' => [],

    // Site name sent as a template value. Null = config('app.name'). Or WhatsApp::siteNameUsing(fn () => ...).
    'site_name' => env('WHATSAPP_SITE_NAME'),

    /*
    | Webhook: "sha256=" + HMAC-SHA256 of the raw body with this secret (SanadWA whsec_...).
    */
    'webhook_secret' => env('WHATSAPP_WEBHOOK_SECRET'),

    'routes' => [
        'webhook' => 'webhooks/sanadwa',          // null to disable
        'webhook_middleware' => ['throttle:120,1'],
        'admin_prefix' => 'whatsapp-tools',       // diagnostics page + contacts export; null to disable
        'admin_middleware' => ['web', 'auth'],    // with Nova installed the Nova Authenticate middleware is used
    ],

    /*
    | Phone numbers are stored as +E164. With a country code set, local spellings are expanded:
    | 0XXXXXXXXX / XXXXXXXXX (national_length digits) / 00CC... / CC0... all become +CC...
    | mobile_prefix + national_length (e.g. 966, 5, 9) makes numbers of that country valid only as mobiles.
    */
    'phone' => [
        'country_code' => env('WHATSAPP_COUNTRY_CODE'), // e.g. 966
        'national_length' => (int) env('WHATSAPP_NATIONAL_LENGTH', 9),
        'mobile_prefix' => env('WHATSAPP_MOBILE_PREFIX'), // e.g. 5
        'example' => env('WHATSAPP_PHONE_EXAMPLE', '+9665XXXXXXXX'),
    ],

    // Display timezone for the chat and the diagnostics page. Null = app.timezone.
    'timezone' => env('WHATSAPP_TIMEZONE'),

    'user_model' => env('WHATSAPP_USER_MODEL', 'App\\Models\\User'),
    'user_phone_column' => 'phone',

    'tables' => [
        'logs' => 'whatsapp_logs',
        'conversations' => 'whatsapp_conversations',
        'contacts' => 'contacts',
        'webhook_deliveries' => 'whatsapp_webhook_deliveries',
    ],

    'keep_webhook_deliveries' => 500,

    // Gate abilities. Resource permissions follow "{ability}{Model}" (viewAnyWhatsappLog, updateContact...).
    'permissions' => [
        'send' => 'whatsapp.send',
        'diagnostics' => 'whatsapp.diagnostics',
        // Roles that hold this permission receive the package permissions on migrate (spatie/laravel-permission).
        'grant_to_roles_with' => null,
    ],

    'nova' => [
        'enabled' => true,
        'register_resources' => true,  // false if you list the resources yourself
        'register_policies' => true,
        'group' => null,               // menu group label; null = "WhatsApp" translated
        'user_resource' => 'App\\Nova\\User',
        'diagnostics_path' => 'whatsapp-diagnostics-tool',
    ],
];
