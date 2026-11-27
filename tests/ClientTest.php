<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Tests;

use Illuminate\Support\Facades\Http;
use MPhpMaster\NovaSanadwaWhatsApp\Concerns\HasWhatsAppTemplate;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappConversation;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog;
use MPhpMaster\NovaSanadwaWhatsApp\Tests\Fixtures\User;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsAppClient;

class ClientTest extends TestCase
{
    public function test_log_driver_records_the_message_and_conversation(): void
    {
        $user = User::create(['name' => 'Sara', 'phone' => '0551234567']);

        $this->assertTrue(app(WhatsAppClient::class)->send('0551234567', 'hello'));

        $log = WhatsappLog::sole();
        $this->assertSame('logged', $log->status);
        $this->assertSame('966551234567', $log->phone);
        $this->assertEquals($user->id, $log->user_id); // matched by any spelling
        $this->assertSame('+966551234567', WhatsappConversation::sole()->phone);
    }

    public function test_closed_window_falls_back_to_the_event_template_then_the_general_one(): void
    {
        $this->sanadwa(['message_template' => 'general_update']);
        Http::fake([
            '*/messages/text' => Http::response(['success' => false, 'code' => 'customer_service_window_closed'], 409),
            '*/messages/template' => Http::response(['success' => true, 'message_id' => 'wamid.1']),
        ]);
        $client = app(WhatsAppClient::class);

        $event = HasWhatsAppTemplateHost::whatsAppTemplate('order_status_update', ["A-\n1", '{site}', 'Done']);
        $this->assertTrue($client->send('0551234567', 'Your order is done', [], $event));
        $this->assertTrue($client->send('0551234567', 'Free text'));

        $templates = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn ($r) => str_ends_with($r->url(), '/messages/template'))->values();
        $this->assertSame('order_status_update', $templates[0]['template_name']);
        $this->assertSame(['A- 1', 'Demo Shop', 'Done'], $templates[0]['template_params']);
        $this->assertSame('general_update', $templates[1]['template_name']);
        $this->assertSame(['Demo Shop', 'Free text'], $templates[1]['template_params']);
        $this->assertSame('https://api.sanadwa.com/v1/messages/template', $templates[0]->url());
        $this->assertSame(2, WhatsappLog::where('status', 'sent')->count());
    }

    public function test_errors_are_translated_and_kept(): void
    {
        $this->sanadwa();
        Http::fake(['*' => Http::response(['code' => 'customer_service_window_closed'], 409)]);
        $client = app(WhatsAppClient::class);

        $this->assertFalse($client->send('0551234567', 'x'));
        $this->assertStringStartsWith('customer_service_window_closed: ', $client->lastError);
        $this->assertSame('failed', WhatsappLog::sole()->status);
    }

    public function test_runtime_settings_override_config_and_template_names(): void
    {
        WhatsApp::resolveSettingsUsing(fn () => ['driver' => 'sanadwa', 'token' => 'pk_db', 'phone_number_id' => '9', 'templates' => ['order_status_update' => 'renamed'], 'empty' => '']);
        WhatsApp::siteNameUsing(fn () => 'Other Site');

        $c = WhatsApp::config();
        $this->assertSame('sanadwa', $c['driver']);
        $this->assertSame('pk_db', $c['token']);
        $this->assertSame(['name' => 'renamed', 'params' => ['Other Site']], HasWhatsAppTemplateHost::whatsAppTemplate('order_status_update', ['{site}']));
    }

    public function test_codes_use_the_otp_template_and_are_hidden_in_the_log(): void
    {
        $this->sanadwa(['otp_template' => 'login_code']);
        Http::fake(['*/messages/template' => Http::response(['success' => true, 'message_id' => 'wamid.2'])]);

        $this->assertTrue(app(WhatsAppClient::class)->sendCode('0551234567', '123456', 'Your code 123456'));

        $log = WhatsappLog::sole();
        $this->assertSame('login_code', $log->template);
        $this->assertStringNotContainsString('123456', $log->body);
        Http::assertSent(fn ($r) => $r['template_params'] === ['123456']);
    }

    public function test_image_needs_an_image_template(): void
    {
        $this->sanadwa();
        Http::fake();
        $client = app(WhatsAppClient::class);

        $this->assertFalse($client->sendImage('0551234567', 'https://example.com/a.jpg', 'hi'));
        $this->assertSame('no_image_template', $client->lastError);

        config()->set('whatsapp.image_template', 'photo_update');
        Http::fake(['*' => Http::response(['success' => true, 'message_id' => 'wamid.3'])]);
        $this->assertTrue($client->sendImage('0551234567', 'https://example.com/a.jpg', 'hi'));
        Http::assertSent(fn ($r) => $r['template_name'] === 'photo_update' && $r['template_components'][0]['type'] === 'header');
    }
}

class HasWhatsAppTemplateHost
{
    use HasWhatsAppTemplate;
}
