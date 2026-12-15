<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('app:create-owner')]
#[Description('Create the initial JobScout Workbench owner account')]
class CreateOwner extends Command
{
    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error('An owner account already exists.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'name' => trim((string) $this->ask('Name')),
            'email' => Str::lower(trim((string) $this->ask('Email address'))),
            'password' => $this->secret('Password', false),
            'password_confirmation' => $this->secret('Confirm password', false),
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::INVALID;
        }

        $credentials = $validator->validated();

        if (strlen($credentials['password']) > 72 || str_contains($credentials['password'], "\0")) {
            $this->error('Use a password of at most 72 bytes with no null characters.');

            return self::INVALID;
        }

        $credentials['password'] = Hash::make($credentials['password']);

        $created = Cache::lock('create-owner', 30)->get(function () use ($credentials): bool {
            if (User::query()->exists()) {
                return false;
            }

            User::query()->create($credentials);

            return true;
        });

        if (! $created) {
            $this->error('An owner account already exists or setup is in progress.');

            return self::FAILURE;
        }

        $this->info('Owner account created.');

        return self::SUCCESS;
    }
}
