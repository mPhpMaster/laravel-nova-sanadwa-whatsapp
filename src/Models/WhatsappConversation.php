<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use MPhpMaster\NovaSanadwaWhatsApp\Support\Phone;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/**
 * One conversation per customer number. Its messages are the message log rows (conversation_id), so sends,
 * replies and delivery statuses all show in it. Customers who write in are added to the contacts.
 */
class WhatsappConversation extends Model
{
    use SoftDeletes;

    public const STATUSES = ['open', 'closed'];

    protected $guarded = ['id'];

    public function getTable()
    {
        return WhatsApp::table('conversations');
    }

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'unread' => 'integer'];
    }

    public function messages(): HasMany { return $this->hasMany(WhatsappLog::class, 'conversation_id'); }
    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function user(): BelongsTo { return $this->belongsTo(WhatsApp::userModel()); }

    /** Contact, then user, then the WhatsApp profile name, then the number. */
    public function displayName(): string
    {
        return (string) ($this->contact?->name ?: $this->user?->name ?: $this->profile_name ?: $this->phone);
    }

    /** True while the customer's 24-hour window is open (free text allowed without a template). */
    public function windowOpen(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subDay());
    }

    /** Attach a new log row to its conversation (created on the first message) and update the summary. */
    public static function track(WhatsappLog $log, ?string $profileName = null): ?self
    {
        $phone = Phone::canonical($log->phone);
        if (! $phone) {
            return null;
        }

        $conversation = static::withTrashed()->firstOrNew(['phone' => $phone]);
        if ($conversation->trashed()) {
            $conversation->restore();
        }
        $inbound = $log->direction === 'in';
        $conversation->fill([
            'user_id' => $conversation->user_id ?: $log->user_id,
            'contact_id' => $conversation->contact_id ?: Contact::query()->where('phone', $phone)->value('id'),
            'profile_name' => $profileName ?: $conversation->profile_name,
            'last_message_at' => $log->created_at ?? now(),
            'last_preview' => mb_substr($log->kind === 'image' ? '📷 '.($log->body ?: '') : (string) $log->body, 0, 250),
            'last_direction' => $log->direction,
        ]);
        if ($inbound) {
            $conversation->status = 'open';
            $conversation->unread = (int) $conversation->unread + 1;
            $conversation->last_inbound_at = $log->created_at ?? now();
        }
        $conversation->save();

        if ($inbound && ! $conversation->contact_id) {
            $contact = Contact::query()->firstOrCreate(['phone' => $phone], ['name' => $profileName, 'source' => 'whatsapp', 'user_id' => $log->user_id]);
            $conversation->forceFill(['contact_id' => $contact->id])->saveQuietly();
        }

        $log->forceFill(['conversation_id' => $conversation->id])->saveQuietly();

        return $conversation;
    }
}
