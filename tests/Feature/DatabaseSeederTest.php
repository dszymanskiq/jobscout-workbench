<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_creates_no_users_when_disabled(): void
    {
        config(['seeding.test_user.enabled' => false]);

        $this->seed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_enabled_seeder_creates_one_user_and_preserves_existing_credentials(): void
    {
        config(['seeding.test_user' => [
            'enabled' => true,
            'name' => 'Test User',
            'email' => 'Owner@example.test',
            'password' => 'a-test-password',
        ]]);

        $this->seed();

        $user = User::query()->sole();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('owner@example.test', $user->email);
        $this->assertTrue(Hash::check('a-test-password', $user->password));

        config([
            'seeding.test_user.email' => 'another@example.test',
            'seeding.test_user.password' => 'different-test-password',
        ]);

        $this->seed();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('owner@example.test', $user->refresh()->email);
        $this->assertTrue(Hash::check('a-test-password', $user->password));
    }

    public function test_the_enabled_seeder_requires_a_password(): void
    {
        config(['seeding.test_user' => [
            'enabled' => true,
            'name' => 'Test User',
            'email' => 'owner@example.test',
            'password' => null,
        ]]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Set SEED_TEST_USER_PASSWORD');

        $this->seed();
    }
}
