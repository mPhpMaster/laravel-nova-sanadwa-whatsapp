<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Tests;

use MPhpMaster\NovaSanadwaWhatsApp\Models\Contact;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappConversation;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappWebhookDelivery;

class WebhookTest extends TestCase
{
    private function hook(array $payload, ?string $secret = 'whsec_test', string $header = 'HTTP_X_SANAD_SIGNATURE_256')
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/sanadwa', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            $header => 'sha256='.hash_hmac('sha256', $body, (string) $secret),
        ], $body);
    }

    public function test_bad_signature_is_refused_and_stored(): void
    {
        $this->sanadwa();
        $this->hook(['event' => 'message.read'], 'wrong')->assertStatus(401);
        $this->assertSame('bad signature', WhatsappWebhookDelivery::sole()->note);
    }

    public function test_inbound_live_shape_creates_conversation_and_contact_once(): void
    {
        $this->sanadwa();
        $payload = ['event_type' => 'message.received', 'payload' => ['payload' => ['from' => '+966551234567', 'message_id' => 'wamid.in', 'type' => 'text', 'text' => 'مرحبا', 'profile_name' => 'Ali']]];

        $this->hook($payload)->assertOk();
        $this->hook($payload, header: 'HTTP_X_SANAD_SIGNATURE')->assertOk(); // retry, documented header

        $this->assertSame(1, WhatsappLog::where('direction', 'in')->count());
        $conversation = WhatsappConversation::sole();
        $this->assertSame(1, $conversation->unread);
        $this->assertTrue($conversation->windowOpen());
        $this->assertSame('Ali', Contact::sole()->name);
        $this->assertSame('whatsapp', Contact::sole()->source);
        $this->assertSame(['inbound', 'duplicate message'], WhatsappWebhookDelivery::orderBy('id')->pluck('note')->all());
    }

    public function test_status_never_steps_back(): void
    {
        $this->sanadwa();
        $log = WhatsappLog::create(['direction' => 'out', 'phone' => '966551234567', 'status' => 'sent', 'provider_message_id' => 'wamid.1']);

        $this->hook(['event' => 'message.read', 'data' => ['provider_msg_id' => 'wamid.1']])->assertOk();
        $this->hook(['event' => 'message.delivered', 'data' => ['provider_msg_id' => 'wamid.1']])->assertOk();
        $this->assertSame('read', $log->fresh()->status);

        $this->hook(['event' => 'message.failed', 'data' => ['provider_msg_id' => 'wamid.1', 'error' => ['code' => 131026, 'title' => 'Undeliverable']]])->assertOk();
        $this->assertSame('[131026] Undeliverable', $log->fresh()->error);
    }
}
