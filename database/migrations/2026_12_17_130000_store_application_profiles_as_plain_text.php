<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->convertProfiles(encrypt: false);
    }

    public function down(): void
    {
        $this->convertProfiles(encrypt: true);
    }

    private function convertProfiles(bool $encrypt): void
    {
        DB::transaction(function () use ($encrypt): void {
            $users = DB::table('users')->select('id', 'application_profile')
                ->whereNotNull('application_profile')->lockForUpdate()->lazyById();

            foreach ($users as $user) {
                $profile = $user->application_profile;

                if (Encrypter::appearsEncrypted($profile) === $encrypt) {
                    continue;
                }

                DB::table('users')->where('id', $user->id)->update([
                    'application_profile' => $encrypt ? Crypt::encryptString($profile) : Crypt::decryptString($profile),
                ]);
            }
        });
    }
};
