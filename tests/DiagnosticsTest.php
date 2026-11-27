<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog;
use MPhpMaster\NovaSanadwaWhatsApp\Tests\Fixtures\User;

class DiagnosticsTest extends TestCase
{
    public function test_page_status_and_webhook_test_for_allowed_users_only(): void
    {
        $this->sanadwa();
        Http::fake(['*/templates' => Http::response(['data' => [['name' => 't1', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Hi {{1}} {{2}}']]]]]), '*' => Http::response(['ok' => true])]);
        $user = User::create(['name' => 'Admin']);

        $this->actingAs($user)->get('/whatsapp-tools/diagnostics')->assertForbidden();

        Gate::define('whatsapp.diagnostics', fn () => true);
        $this->actingAs($user)->get('/whatsapp-tools/diagnostics')->assertOk()->assertSee('diagnostics\\/status', false);
        $status = $this->actingAs($user)->getJson('/whatsapp-tools/diagnostics/status')->assertOk()->json();
        $this->assertSame('pk_test…', $status['key_prefix']);
        $this->assertArrayNotHasKey('token', $status);
        $this->assertSame(2, $status['templates']['rows'][0]['params']);

        $this->actingAs($user)->postJson('/whatsapp-tools/diagnostics/webhook-test', ['from' => '0551234567'])->assertOk()->assertJson(['ok' => true]);
        $this->assertStringEndsWith('(test)', WhatsappLog::where('direction', 'in')->sole()->body);
    }
}
