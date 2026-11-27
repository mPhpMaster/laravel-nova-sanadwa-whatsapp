<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappWebhookDelivery;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsAppClient;

/**
 * Diagnostics page: settings check, live SanadWA status (health, balance, numbers, templates with their review
 * status), a real test send that shows the full error, a signed-webhook test against our own endpoint, recent
 * failures and every webhook received. Ability: config('whatsapp.permissions.diagnostics').
 * Secrets are never shown: only whether they are set and the key's prefix.
 */
class DiagnosticsController extends Controller
{
    protected function authorizeUser(Request $request): void
    {
        abort_unless((bool) $request->user()?->can(WhatsApp::permission('diagnostics')), 403);
    }

    public function show(Request $request)
    {
        $this->authorizeUser($request);

        return view('whatsapp::diagnostics');
    }

    public function status(Request $request, WhatsAppClient $client): JsonResponse
    {
        $this->authorizeUser($request);
        $c = $client->config();
        $token = (string) ($c['token'] ?? '');

        $payload = [
            'driver' => $c['driver'],
            'configured' => $client->isConfigured(),
            'key_prefix' => $token !== '' ? substr($token, 0, 8).'…' : null,
            'phone_number_id' => $c['phone_number_id'] ?? null,
            'otp_template' => $c['otp_template'] ?? null,
            'message_template' => $c['message_template'] ?? null,
            'image_template' => $c['image_template'] ?? null,
            'template_language' => ($c['template_language'] ?? null) ?: 'ar',
            'site_name' => WhatsApp::siteName(),
            'secret_set' => filled($c['webhook_secret'] ?? null),
            'webhook_url' => \Illuminate\Support\Facades\Route::has('whatsapp.webhook') ? route('whatsapp.webhook') : null,
            'last_webhook' => WhatsappWebhookDelivery::query()->latest('id')->value('created_at')?->toIso8601String(),
            'last_inbound' => WhatsappLog::query()->where('direction', 'in')->latest('id')->value('created_at')?->toIso8601String(),
            'sent_24h' => WhatsappLog::query()->where('direction', 'out')->where('created_at', '>=', now()->subDay())->count(),
            'failed_24h' => WhatsappLog::query()->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
        ];

        if ($c['driver'] !== 'sanadwa') {
            return response()->json($payload);
        }

        // Each call on its own so one failure (e.g. an empty balance) never blanks the page.
        foreach (['health' => '/health', 'balance' => '/balance', 'numbers' => '/phone-numbers'] as $key => $path) {
            $payload[$key] = $client->sanadwaGet($path);
        }
        $templates = $client->sanadwaGet('/templates');
        $rows = data_get($templates, 'json.data', data_get($templates, 'json.templates', data_get($templates, 'json')));
        $payload['templates'] = [
            'ok' => $templates['ok'],
            'status' => $templates['status'],
            'error' => $templates['ok'] ? null : ($templates['error'] ?? data_get($templates, 'json.message') ?? $templates['body'] ?? null),
            'rows' => is_array($rows) && array_is_list($rows) ? array_map(fn ($t) => [
                'name' => $t['name'] ?? null,
                'language' => $t['language'] ?? ($t['template_language'] ?? null),
                'category' => $t['category'] ?? null,
                'status' => $t['status'] ?? null,
                'params' => static::countParams($t),
                'header' => static::headerFormat($t),
                'reason' => $t['rejected_reason'] ?? ($t['reason'] ?? null),
            ], $rows) : [],
        ];

        return response()->json($payload);
    }

    /** Highest {{n}} in the template body: how many values a send must fill. */
    protected static function countParams(array $template): int
    {
        $max = 0;
        foreach ((array) ($template['components'] ?? []) as $component) {
            preg_match_all('/\{\{\s*(\d+)\s*\}\}/', (string) ($component['text'] ?? ''), $m);
            $max = max($max, ...array_map('intval', $m[1] ?: [0]));
        }
        if ($max === 0 && isset($template['body'])) {
            preg_match_all('/\{\{\s*(\d+)\s*\}\}/', (string) $template['body'], $m);
            $max = max(0, ...array_map('intval', $m[1] ?: [0]));
        }

        return $max;
    }

    protected static function headerFormat(array $template): ?string
    {
        foreach ((array) ($template['components'] ?? []) as $component) {
            if (strtoupper((string) ($component['type'] ?? '')) === 'HEADER') {
                return strtoupper((string) ($component['format'] ?? 'TEXT'));
            }
        }

        return null;
    }

    /** A real send (costs a message): text, a template with values, or the image template; full error back. */
    public function send(Request $request, WhatsAppClient $client): JsonResponse
    {
        $this->authorizeUser($request);
        $data = $request->validate([
            'to' => ['required', 'string', 'max:32'],
            'mode' => ['required', 'in:text,template'],
            'text' => ['required_if:mode,text', 'nullable', 'string', 'max:4000'],
            'template' => ['required_if:mode,template', 'nullable', 'string', 'max:128'],
            'params' => ['nullable', 'array', 'max:10'],
            'params.*' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'url', 'max:500'],
        ]);

        $started = microtime(true);
        $log = ['sent_by' => $request->user()->id];
        $ok = $data['mode'] === 'text'
            ? $client->send($data['to'], (string) $data['text'], $log)
            : $client->sendTemplate($data['to'], (string) $data['template'], array_values(array_filter(array_map('strval', $data['params'] ?? []), fn ($v) => $v !== '')), $log, $data['image_url'] ?? null);

        return response()->json([
            'ok' => $ok,
            'to' => '+'.WhatsAppClient::normalizeNumber($data['to']),
            'message_id' => $client->lastMessageId(),
            'error' => $ok ? null : $client->lastError,
            'took_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }

    /**
     * Sign a sample customer message with the saved secret and run it through our webhook endpoint (in-process, so it
     * works even when the server cannot call itself). The test message shows in the log marked (test).
     */
    public function webhookTest(Request $request): JsonResponse
    {
        $this->authorizeUser($request);
        $data = $request->validate(['from' => ['nullable', 'string', 'max:32'], 'shape' => ['nullable', 'in:live,docs']]);
        $secret = (string) (WhatsApp::get('webhook_secret') ?? '');
        if ($secret === '') {
            return response()->json(['ok' => false, 'error' => __('whatsapp::whatsapp.diagnostics.no_secret')], 422);
        }

        $message = [
            'from' => '+'.(WhatsAppClient::normalizeNumber($data['from'] ?? '') ?: '10000000000'),
            'message_id' => 'diag-'.Str::random(12),
            'type' => 'text',
            'text' => __('whatsapp::whatsapp.diagnostics.test_text'),
            'profile_name' => 'Test',
            'test' => true,
        ];
        $body = ($data['shape'] ?? 'live') === 'live'
            ? ['event_type' => 'message.received', 'created_at' => now()->toIso8601String(), 'payload' => ['payload' => $message]]
            : ['event' => 'inbound.message', 'data' => $message];
        $raw = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $sub = Request::create(route('whatsapp.webhook', [], false), 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANAD_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, $secret),
        ], $raw);
        $response = app(SanadwaWebhookController::class)($sub);

        return response()->json(['ok' => $response->getStatusCode() === 200, 'status' => $response->getStatusCode(), 'body' => $body]);
    }

    /** Recent failed sends with their full reason. */
    public function failures(Request $request): JsonResponse
    {
        $this->authorizeUser($request);

        return response()->json(WhatsappLog::query()->where('status', 'failed')->latest('id')->limit(30)
            ->get(['id', 'created_at', 'phone', 'kind', 'template', 'body', 'error'])
            ->map(fn ($l) => $l->toArray() + ['url' => class_exists(\Laravel\Nova\Nova::class) ? url(trim((string) config('nova.path', '/nova'), '/').'/resources/whatsapp-logs/'.$l->id) : null]));
    }

    /** Webhooks as received (newest first), with headers and body. */
    public function deliveries(Request $request): JsonResponse
    {
        $this->authorizeUser($request);

        return response()->json(WhatsappWebhookDelivery::query()->latest('id')->limit(40)->get());
    }
}
