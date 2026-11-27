<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MPhpMaster\NovaSanadwaWhatsApp\Tests\Fixtures\User;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsAppServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WhatsAppServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('whatsapp.user_model', User::class);
        $app['config']->set('whatsapp.phone.country_code', '966');
        $app['config']->set('whatsapp.phone.mobile_prefix', '5');
        $app['config']->set('whatsapp.site_name', 'Demo Shop');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
    }

    protected function tearDown(): void
    {
        WhatsApp::resolveSettingsUsing(null);
        WhatsApp::siteNameUsing(null);
        parent::tearDown();
    }

    protected function sanadwa(array $extra = []): void
    {
        config()->set('whatsapp', array_merge(config('whatsapp'), [
            'driver' => 'sanadwa', 'token' => 'pk_test', 'phone_number_id' => '111', 'webhook_secret' => 'whsec_test',
        ], $extra));
    }
}
