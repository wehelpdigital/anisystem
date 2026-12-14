<?php

namespace Tests\Feature\Newsletter;

use App\Support\Newsletter\OnboardImport;
use Illuminate\Support\Facades\DB;

/** Reading the old list in: the columns, the checks, and nobody twice. */
class OnboardImportTest extends NewsletterTestCase
{
    public function test_a_csv_with_a_header_keeps_name_farm_crop_and_location(): void
    {
        $csv = "Pangalan,Email Address,Farm name,Tanim,Probinsya\n"
            . "Juan Dela Cruz,Juan.DelaCruz@Gmail.com ,Bukid ni Juan,Palay,Nueva Ecija\n"
            . "\"Cruz, Maria\",maria@yahoo.com.ph,,Mais,Isabela\n";
        $r = OnboardImport::run($csv, 'Test');

        $this->assertSame(2, $r['added']);
        $juan = DB::table('as_nl_onboard_people')->where('email', 'juan.delacruz@gmail.com')->first();
        $this->assertSame('Juan Dela Cruz', $juan->name);
        $this->assertSame('Bukid ni Juan', $juan->farm);
        $this->assertSame('Palay', $juan->crop);
        $this->assertSame('Nueva Ecija', $juan->location);
        $this->assertSame('waiting', $juan->status);
        $this->assertSame('Cruz, Maria', DB::table('as_nl_onboard_people')->where('email', 'maria@yahoo.com.ph')->value('name'));
    }

    public function test_a_pasted_list_without_a_header_finds_the_addresses(): void
    {
        $r = OnboardImport::run("Pedro Santos <pedro@gmail.com>\nana@gmail.com\tAna Reyes\nlito@outlook.com; Lito");

        $this->assertSame(3, $r['added']);
        $this->assertSame('Pedro Santos', DB::table('as_nl_onboard_people')->where('email', 'pedro@gmail.com')->value('name'));
        $this->assertSame('Ana Reyes', DB::table('as_nl_onboard_people')->where('email', 'ana@gmail.com')->value('name'));
    }

    public function test_every_check_and_the_dedupe(): void
    {
        DB::table('anisystem_users')->insert(['email' => 'Member@Gmail.com', 'firstName' => 'Mem', 'deleteStatus' => 1]);
        DB::table('as_nl_audience')->insert([
            ['email' => 'sub@gmail.com', 'name' => 'Sub', 'cells' => '["all"]', 'unsubscribed' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['email' => 'gone@gmail.com', 'name' => 'Gone', 'cells' => '[]', 'unsubscribed' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $list = implode("\n", [
            'email,name',
            'good@gmail.com,Good',
            'GOOD@gmail.com,Good again',      // the same address twice in the file
            'not-an-email,Nobody',
            'info@farmco.ph,Office',          // a shared inbox
            'juan@gmial.com,Typo',            // a mistyped domain
            'test@gmail.com,Filler',
            'someone@mailinator.com,Throwaway',
            'member@gmail.com,Member',
            'sub@gmail.com,Subscriber',
            'gone@gmail.com,Unsubscribed',
            'farmer@nomail-here.ph,No mail server',
            'farmer@realfarm.ph,Real farm',
        ]);
        $r = OnboardImport::run($list, 'Test');

        $this->assertSame(2, $r['added'], 'good@gmail.com and farmer@realfarm.ph');
        $this->assertSame(1, $r['duplicates']);
        $this->assertSame(9, $r['skipped']);
        $this->assertEquals(['invalid' => 1, 'role' => 1, 'junk' => 3, 'member' => 1, 'subscriber' => 1, 'unsubscribed' => 1, 'nomx' => 1], $r['reasons']);
        $this->assertStringContainsString('juan@gmail.com', DB::table('as_nl_onboard_people')->where('email', 'juan@gmial.com')->value('checkNote'));
        $this->assertSame('skipped', DB::table('as_nl_onboard_people')->where('email', 'gone@gmail.com')->value('status'));
        $this->assertSame('waiting', DB::table('as_nl_onboard_people')->where('email', 'farmer@realfarm.ph')->value('status'));

        // The same list again: everyone is known, nobody added twice.
        $again = OnboardImport::run($list, 'Test');
        $this->assertSame(0, $again['added']);
        $this->assertSame(11, $again['already']);
        $this->assertSame(11, DB::table('as_nl_onboard_people')->count());
    }

    public function test_a_list_without_addresses_is_refused_in_words(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No email addresses found');
        OnboardImport::run("name,town\nJuan,Gapan\n");
    }
}
