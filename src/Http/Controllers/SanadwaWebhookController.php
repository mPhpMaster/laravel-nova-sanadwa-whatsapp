<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappWebhookDelivery;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/**
 * SanadWA webhook → message log and conversations: customer messages and delivery updates
 * (message.sent / delivered / read / failed). Signed: "sha256=" + HMAC-SHA256 of the raw body with the whsec_ secret
 * (config / settings key webhook_secret).
 *
 * Live API quirks:
 *  - the signature header is X-Sanad-Signature-256 (the docs say X-Sanad-Signature): both are accepted;
 *  - the envelope can be {"event","data"} (docs) or {"event_type", "payload": {"payload": {...}}} (live);
 *  - customer messages may arrive as "message.received" or another name, so any non-status event with a sender counts;
 *  - X-Sanad-Delivery-Id may be missing, so inbound messages are also de-duplicated by their message id.
 * Every delivery is kept in whatsapp_webhook_deliveries for the diagnostics page.
 */
class SanadwaWebhookController extends Controller
{
    public const STATUS_EVENTS = ['message.sent', 'message.delivered', 'message.read', 'message.failed'];

    public const IGNORED_EVENTS = ['webhook.test', 'ping'];

    protected const FROM_KEYS = ['from', 'from_phone', 'sender', 'wa_id', 'phone', 'from_number'];
    protected const TEXT_KEYS = ['text', 'body', 'message', 'text.body', 'message.text', 'content', 'button.text', 'button.payload'];
    protected const ID_KEYS = ['message_id', 'messageId', 'provider_msg_id', 'wamid', 'id', 'raw.message_id'];
    protected const STATUS_ID_KEYS = ['provider_msg_id', 'message_id', 'messageId', 'wamid', 'raw.message_id', 'raw.id'];
    protected const TYPE_KEYS = ['type', 'message_type', 'messageType'];
    protected const NAME_KEYS = ['profile_name', 'contact.name', 'sender_name', 'push_name', 'profileName', 'name'];

    public function __invoke(Request $request): JsonResponse
    {
        $raw = (string) $request->getContent();
        $secret = (string) (WhatsApp::get('webhook_secret') ?? '');
        $signature = (string) ($request->header('X-Sanad-Signature-256') ?? $request->header('X-Sanad-Signature', ''));
        $valid = $secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $signature);

        $parsed = json_decode($raw, true);
        $parsed = is_array($parsed) ? $parsed : [];
        $event = (string) ($parsed['event_type'] ?? $parsed['event'] ?? '');

        $delivery = WhatsappWebhookDelivery::store($event, $valid, $raw, $request);

        if (! $valid) {
            $delivery?->forceFill(['response_status' => 401, 'note' => $secret === '' ? 'no webhook secret' : 'bad signature'])->save();

            return response()->json(['ok' => false], 401);
        }

        $deliveryId = (string) $request->header('X-Sanad-Delivery-Id', '');
        if ($deliveryId !== '' && ! Cache::add('sanadwa-delivery:'.$deliveryId, 1, now()->addDays(2))) {
            $delivery?->forceFill(['response_status' => 200, 'note' => 'duplicate'])->save();

            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        $data = static::unwrap($parsed);
        $note = match (true) {
            in_array($event, self::STATUS_EVENTS, true) => $this->status(substr($event, 8), $data),
            in_array($event, self::IGNORED_EVENTS, true) => 'ignored',
            default => $this->inbound($data, $event),
        };
        $delivery?->forceFill(['response_status' => 200, 'note' => $note])->save();

        return response()->json(['ok' => true]);
    }

    /** The message object, whichever envelope the API used. */
    public static function unwrap(array $parsed): array
    {
        $data = $parsed['data'] ?? $parsed['payload'] ?? null;
        for ($i = 0; is_array($data) && isset($data['payload']) && is_array($data['payload']) && $i < 3; $i++) {
            $data = $data['payload'];
        }

        return is_array($data) ? $data : [];
    }

    protected static function first(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $v = data_get($data, $key);
            if (is_string($v) && trim($v) !== '') {
                return $v;
            }
            if (is_int($v) || is_float($v)) {
                return (string) $v;
            }
        }

        return null;
    }

    protected function inbound(array $data, string $event): string
    {
        $from = preg_replace('/\D+/', '', (string) static::first($data, self::FROM_KEYS));
        if ($from === '') {
            return 'no sender ('.($event ?: 'no event').')';
        }

        $id = static::first($data, self::ID_KEYS);
        if ($id && WhatsappLog::query()->where('direction', 'in')->where('provider_message_id', $id)->exists()) {
            return 'duplicate message';
        }

        $type = static::first($data, self::TYPE_KEYS) ?? 'text';
        $text = static::first($data, self::TEXT_KEYS);
        if (! $text && ! empty($data['media'])) {
            $text = '['.$type.'] '.($data['media']['caption'] ?? $data['media']['filename'] ?? '');
        }

        WhatsappLog::record([
            'direction' => 'in',
            'phone' => $from,
            'kind' => 'inbound',
            'body' => mb_substr(trim((string) ($text ?? '['.$type.']')), 0, 4000).(! empty($data['test']) ? ' (test)' : ''),
            'status' => 'received',
            'provider_message_id' => $id,
            'driver' => 'sanadwa',
            'sent_by' => null,
            'status_at' => now(),
            'profile_name' => static::first($data, self::NAME_KEYS),
        ]);

        return 'inbound';
    }

    protected function status(string $status, array $data): string
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($k) => static::first($data, [$k]), self::STATUS_ID_KEYS))));
        $log = $ids ? WhatsappLog::query()->where('direction', 'out')->whereIn('provider_message_id', $ids)->latest('id')->first() : null;
        if (! $log) {
            return 'status '.$status.': message not sent by the site'; // a console or campaign message
        }

        // Out-of-order webhooks: never step back (read stays read when a late "delivered" arrives).
        if ((WhatsappLog::RANK[$status] ?? 0) < (WhatsappLog::RANK[$log->status] ?? 0)) {
            return 'status '.$status.': older than '.$log->status;
        }

        $error = $data['error'] ?? data_get($data, 'raw.error') ?? null;
        $log->forceFill([
            'status' => $status,
            'status_at' => now(),
            'error' => $status === 'failed'
                ? (is_array($error)
                    ? trim(implode(' ', array_filter([isset($error['code']) ? '['.$error['code'].']' : null, $error['title'] ?? null, $error['message'] ?? null])))
                    : (string) $error) ?: 'failed'
                : $log->error,
        ])->save();

        return 'status '.$status;
    }
}
