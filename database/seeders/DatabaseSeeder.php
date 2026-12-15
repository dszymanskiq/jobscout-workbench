<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (config('seeding.test_user.enabled') !== true) {
            return;
        }

        Cache::lock('seed-test-user', 30)->block(5, function (): void {
            if (User::query()->exists()) {
                return;
            }

            $credentials = Validator::make([
                'name' => trim((string) config('seeding.test_user.name')),
                'email' => Str::lower(trim((string) config('seeding.test_user.email'))),
                'password' => config('seeding.test_user.password'),
            ], [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', Password::defaults()],
            ], [
                'email.required' => 'Set SEED_TEST_USER_EMAIL when test user seeding is enabled.',
                'password.required' => 'Set SEED_TEST_USER_PASSWORD when test user seeding is enabled.',
            ])->validate();

            $password = $credentials['password'];

            if (strlen($password) > 72 || str_contains($password, "\0")) {
                throw ValidationException::withMessages([
                    'password' => 'Use a seed password of at most 72 bytes with no null characters.',
                ]);
            }

            $credentials['password'] = Hash::make($password);

            User::query()->create($credentials);
        });
    }
}
