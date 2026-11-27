<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use MPhpMaster\NovaSanadwaWhatsApp\Support\Phone;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** One WhatsApp message sent or received (WhatsAppClient, webhook). */
class WhatsappLog extends Model
{
    public const STATUSES = ['sent', 'delivered', 'read', 'failed', 'received', 'logged'];

    public const KINDS = ['text', 'template', 'code', 'image', 'inbound'];

    /** Status order: a late "delivered" never overwrites "read" (webhooks can arrive out of order). */
    public const RANK = ['logged' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4, 'received' => 0];

    protected $guarded = ['id'];

    public function getTable()
    {
        return WhatsApp::table('logs');
    }

    protected function casts(): array
    {
        return ['status_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(WhatsApp::userModel()); }
    public function sender(): BelongsTo { return $this->belongsTo(WhatsApp::userModel(), 'sent_by'); }
    public function conversation(): BelongsTo { return $this->belongsTo(WhatsappConversation::class, 'conversation_id'); }

    /** Record safely: a logging failure never breaks a send. Pass profile_name to name the conversation. */
    public static function record(array $attributes): ?self
    {
        try {
            $profileName = $attributes['profile_name'] ?? null;
            unset($attributes['profile_name']);
            if (! empty($attributes['phone']) && empty($attributes['user_id'])) {
                $attributes['user_id'] = WhatsApp::userIdForPhone($attributes['phone']);
            }
            if (! array_key_exists('sent_by', $attributes)) {
                $attributes['sent_by'] = ($attributes['direction'] ?? 'out') === 'out' ? auth()->id() : null;
            }

            $log = static::create($attributes);
            try {
                WhatsappConversation::track($log, $profileName);
            } catch (\Throwable $e) {
                Log::warning('[whatsapp-conversation] '.$e->getMessage());
            }

            return $log;
        } catch (\Throwable $e) {
            Log::warning('[whatsapp-log] '.$e->getMessage());

            return null;
        }
    }

    /** @deprecated use Phone::variants() */
    public static function phoneVariants(string $phone): array
    {
        return Phone::variants($phone);
    }
}
