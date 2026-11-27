<?php

namespace MPhpMaster\NovaSanadwaWhatsApp;

use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use MPhpMaster\NovaSanadwaWhatsApp\Channels\WhatsAppChannel;

class WhatsAppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/whatsapp.php', 'whatsapp');
        $this->app->singleton(WhatsAppClient::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'whatsapp');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'whatsapp');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // via() may return 'whatsapp' or WhatsAppChannel::class.
        $this->app->make(ChannelManager::class)->extend('whatsapp', fn ($app) => $app->make(WhatsAppChannel::class));

        if (config('whatsapp.nova.register_policies', true)) {
            Gate::policy(Models\WhatsappLog::class, Policies\WhatsappLogPolicy::class);
            Gate::policy(Models\WhatsappConversation::class, Policies\WhatsappConversationPolicy::class);
            Gate::policy(Models\Contact::class, Policies\ContactPolicy::class);
        }

        if (config('whatsapp.nova.enabled', true) && class_exists(\Laravel\Nova\Nova::class)) {
            $this->app->booted(fn () => Nova\NovaWhatsApp::boot());
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/whatsapp.php' => config_path('whatsapp.php')], 'whatsapp-config');
            $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/whatsapp')], 'whatsapp-lang');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/whatsapp')], 'whatsapp-views');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'whatsapp-migrations');
        }
    }
}
