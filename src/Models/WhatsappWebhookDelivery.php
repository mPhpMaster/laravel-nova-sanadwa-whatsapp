<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** Every webhook call as received (body + headers), for the diagnostics page. The latest N are kept. */
class WhatsappWebhookDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function getTable()
    {
        return WhatsApp::table('webhook_deliveries');
    }

    protected function casts(): array
    {
        return ['headers' => 'array', 'signature_ok' => 'boolean'];
    }

    public static function store(string $event, bool $valid, string $raw, Request $request): ?self
    {
        try {
            $headers = collect($request->headers->all())
                ->filter(fn ($v, $k) => str_starts_with($k, 'x-') || in_array($k, ['content-type', 'user-agent'], true))
                ->map(fn ($v) => implode(', ', (array) $v))->all();
            $row = static::create([
                'event' => mb_substr($event, 0, 60) ?: null,
                'signature_ok' => $valid,
                'headers' => $headers,
                'body' => mb_substr($raw, 0, 20000),
            ]);
            $keep = (int) config('whatsapp.keep_webhook_deliveries', 500);
            if ($keep > 0 && $row->id % 50 === 0) {
                static::query()->where('id', '<=', $row->id - $keep)->delete();
            }

            return $row;
        } catch (\Throwable $e) {
            Log::warning('[whatsapp-webhook] '.$e->getMessage());

            return null;
        }
    }
}
