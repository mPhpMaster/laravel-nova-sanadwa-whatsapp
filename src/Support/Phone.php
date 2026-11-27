<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Support;

/**
 * Phone numbers for WhatsApp gateways. Stored as +E164; sent as international digits.
 * Local spellings are expanded with config('whatsapp.phone.country_code').
 */
class Phone
{
    protected static function country(): ?string
    {
        $cc = preg_replace('/\D+/', '', (string) config('whatsapp.phone.country_code'));

        return $cc !== '' ? $cc : null;
    }

    protected static function nationalLength(): int
    {
        return (int) config('whatsapp.phone.national_length', 9) ?: 9;
    }

    /** International digits without "+" or "00"; Arabic-Indic digits accepted. */
    public static function normalize(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', strtr((string) $number, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]));
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '00')) {
            return ltrim(static::stripTrunk(substr($digits, 2)), '0');
        }

        $cc = static::country();
        $n = static::nationalLength();
        if ($cc) {
            if (strlen($digits) === $n + 1 && $digits[0] === '0') {
                return $cc.substr($digits, 1);           // 05XXXXXXXX
            }
            if (strlen($digits) === $n && $digits[0] !== '0' && ! str_starts_with($digits, $cc)) {
                return $cc.$digits;                       // 5XXXXXXXX
            }
        }

        return ltrim(static::stripTrunk($digits), '0');
    }

    /** CC0XXXXXXXXX → CCXXXXXXXXX (a trunk 0 written after the country code). */
    protected static function stripTrunk(string $digits): string
    {
        $cc = static::country();
        if ($cc && str_starts_with($digits, $cc.'0') && strlen($digits) === strlen($cc) + static::nationalLength() + 1) {
            return $cc.substr($digits, strlen($cc) + 1);
        }

        return $digits;
    }

    /** +E164, or null when empty. */
    public static function canonical(?string $number): ?string
    {
        $digits = static::normalize($number);

        return $digits === '' ? null : '+'.$digits;
    }

    /** 8 to 15 digits; numbers of the configured country must be mobiles when mobile_prefix is set. */
    public static function valid(?string $canonical): bool
    {
        if (! is_string($canonical) || ! preg_match('/^\+[1-9]\d{7,14}$/', $canonical)) {
            return false;
        }
        $cc = static::country();
        $mobile = (string) config('whatsapp.phone.mobile_prefix');
        if (! $cc || $mobile === '' || ! str_starts_with($canonical, '+'.$cc)) {
            return true;
        }
        $national = substr($canonical, strlen($cc) + 1);

        return strlen($national) === static::nationalLength() && str_starts_with($national, $mobile);
    }

    /** Every spelling a number may be stored as: digits, +digits and the local 0… form. */
    public static function variants(string $phone): array
    {
        $digits = static::normalize($phone);
        if ($digits === '') {
            return [];
        }
        $cc = static::country();
        $local = $cc && str_starts_with($digits, $cc) ? '0'.substr($digits, strlen($cc)) : null;

        return array_values(array_unique(array_filter([$digits, '+'.$digits, $local])));
    }
}
