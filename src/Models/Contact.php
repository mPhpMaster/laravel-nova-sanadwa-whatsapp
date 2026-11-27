<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use MPhpMaster\NovaSanadwaWhatsApp\Support\Phone;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** WhatsApp contact. Phone stored as +E164 and linked to the user with the same number. */
class Contact extends Model
{
    use SoftDeletes;

    public const SOURCES = ['manual', 'import', 'whatsapp'];

    protected $guarded = ['id'];

    public function getTable()
    {
        return WhatsApp::table('contacts');
    }

    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => Phone::canonical($value));
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact) {
            if ($contact->isDirty('phone') && ! $contact->user_id && $contact->phone) {
                $contact->user_id = WhatsApp::userIdForPhone($contact->phone);
            }
        });
        static::saved(function (Contact $contact) {
            WhatsappConversation::query()->where('phone', $contact->phone)->whereNull('contact_id')->update(['contact_id' => $contact->id]);
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(WhatsApp::userModel()); }

    public function conversation(): HasOne { return $this->hasOne(WhatsappConversation::class); }

    /** Find by any spelling of the number. */
    public static function findByPhone(?string $phone): ?self
    {
        $canonical = Phone::canonical($phone);

        return $canonical ? static::query()->where('phone', $canonical)->first() : null;
    }

    public function displayName(): string
    {
        return (string) ($this->name ?: $this->user?->name ?: $this->phone);
    }

    /**
     * Import a CSV of name and phone (either order, header row optional, comma or semicolon).
     * Existing numbers get a name when theirs is empty; invalid numbers are skipped.
     *
     * @return array{int,int,int} added, updated, skipped
     */
    public static function importCsv(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $added = $updated = $skipped = 0;
        foreach (preg_split('/\r\n|\r|\n/', $csv) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cols = array_map(fn ($c) => trim((string) $c), str_getcsv($line, substr_count($line, ';') > substr_count($line, ',') ? ';' : ',', '"', '\\'));
            [$name, $raw] = Phone::valid(Phone::canonical($cols[1] ?? '')) ? [$cols[0] ?? '', $cols[1]] : [$cols[1] ?? '', $cols[0] ?? ''];
            $phone = Phone::canonical($raw);
            if (! Phone::valid($phone)) {
                $skipped++;

                continue;
            }
            $contact = static::withTrashed()->where('phone', $phone)->first();
            if ($contact) {
                if ($contact->trashed()) {
                    $contact->restore();
                }
                if (! $contact->name && $name !== '') {
                    $contact->update(['name' => mb_substr($name, 0, 150)]);
                }
                $updated++;
            } else {
                static::create(['name' => $name !== '' ? mb_substr($name, 0, 150) : null, 'phone' => $phone, 'source' => 'import']);
                $added++;
            }
        }

        return [$added, $updated, $skipped];
    }
}
