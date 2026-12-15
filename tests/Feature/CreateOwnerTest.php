<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateOwnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_creates_one_owner_with_a_hashed_password(): void
    {
        $this->artisan('app:create-owner')
            ->expectsQuestion('Name', 'Test Owner')
            ->expectsQuestion('Email address', 'Owner@example.test')
            ->expectsQuestion('Password', 'a-test-password')
            ->expectsQuestion('Confirm password', 'a-test-password')
            ->assertSuccessful();

        $owner = User::query()->sole();

        $this->assertSame('owner@example.test', $owner->email);
        $this->assertTrue(Hash::check('a-test-password', $owner->password));

        $this->artisan('app:create-owner')
            ->expectsOutput('An owner account already exists.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_the_command_requires_matching_passwords(): void
    {
        $this->artisan('app:create-owner')
            ->expectsQuestion('Name', 'Test Owner')
            ->expectsQuestion('Email address', 'owner@example.test')
            ->expectsQuestion('Password', 'a-test-password')
            ->expectsQuestion('Confirm password', 'different-password')
            ->assertExitCode(2);

        $this->assertDatabaseCount('users', 0);
    }
}
