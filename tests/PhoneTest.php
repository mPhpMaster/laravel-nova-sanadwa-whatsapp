<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Tests;

use MPhpMaster\NovaSanadwaWhatsApp\Support\Phone;

class PhoneTest extends TestCase
{
    public function test_local_spellings_become_e164(): void
    {
        foreach (['0551234567', '551234567', '966551234567', '+966551234567', '00966551234567', '9660551234567', '٠٥٥١٢٣٤٥٦٧'] as $raw) {
            $this->assertSame('+966551234567', Phone::canonical($raw), $raw);
        }
        $this->assertSame('+201001234567', Phone::canonical('+20 100 123 4567'));
        $this->assertNull(Phone::canonical(''));
    }

    public function test_validity_and_variants(): void
    {
        $this->assertTrue(Phone::valid('+966551234567'));
        $this->assertFalse(Phone::valid('+966112345678')); // landline when mobile_prefix is 5
        $this->assertTrue(Phone::valid('+201001234567'));
        $this->assertFalse(Phone::valid('+123'));
        $this->assertSame(['966551234567', '+966551234567', '0551234567'], Phone::variants('0551234567'));
    }

    public function test_without_country_code_numbers_are_kept(): void
    {
        config()->set('whatsapp.phone.country_code', null);
        $this->assertSame('+551234567', Phone::canonical('0551234567'));
    }
}
