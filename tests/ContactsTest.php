<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Tests;

use MPhpMaster\NovaSanadwaWhatsApp\Models\Contact;
use MPhpMaster\NovaSanadwaWhatsApp\Tests\Fixtures\User;

class ContactsTest extends TestCase
{
    public function test_csv_import_and_user_link(): void
    {
        $user = User::create(['name' => 'Huda', 'phone' => '+966551111111']);
        Contact::create(['phone' => '0552222222']);

        [$added, $updated, $skipped] = Contact::importCsv("\xEF\xBB\xBFname,phone\nHuda,0551111111\n0552222222;Omar\nBad,123\n");

        $this->assertSame([1, 1, 2], [$added, $updated, $skipped]);
        $this->assertEquals($user->id, Contact::findByPhone('551111111')->user_id);
        $this->assertSame('Omar', Contact::findByPhone('+966552222222')->name);
    }
}
