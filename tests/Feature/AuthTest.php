<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    // ── POST /api/auth/register-or-signin ────────────────────────────────────

    public function test_register_creates_new_user_with_email(): void
    {
        $response = $this->postJson('/api/auth/register-or-signin', [
            'email' => 'new@example.com',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'user_id', 'channel', 'expires_at'])
            ->assertJsonFragment(['channel' => 'Email']);

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'User']);
        $this->assertDatabaseCount('verification_tokens', 1);
    }

    public function test_register_creates_new_user_with_phone(): void
    {
        $response = $this->postJson('/api/auth/register-or-signin', [
            'phone_number' => '+963911000001',
        ]);

        $response->assertOk()
            ->assertJsonFragment(['channel' => 'WhatsApp']);

        $this->assertDatabaseHas('users', ['phone_number' => '+963911000001']);
    }

    public function test_signin_reuses_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.com']);

        $this->postJson('/api/auth/register-or-signin', ['email' => 'existing@example.com'])
            ->assertOk();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('verification_tokens', 1);
    }

    public function test_register_requires_email_or_phone(): void
    {
        $this->postJson('/api/auth/register-or-signin', [])
            ->assertUnprocessable();
    }

    public function test_new_user_is_created_unverified(): void
    {
        $this->postJson('/api/auth/register-or-signin', ['email' => 'fresh@example.com']);

        $this->assertDatabaseHas('users', [
            'email'       => 'fresh@example.com',
            'is_verified' => false,
        ]);
    }

    // ── POST /api/auth/verify-otp ─────────────────────────────────────────────

    public function test_verify_otp_returns_jwt_token(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'verify@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id'    => $user->id,
            'otp_code'   => '123456',
            'channel'    => 'Email',
            'expires_at' => Carbon::now()->addMinutes(5),
            'is_used'    => false,
        ]);

        $response = $this->postJson('/api/auth/verify-otp', [
            'email'    => 'verify@example.com',
            'otp_code' => '123456',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'token', 'token_type', 'user'])
            ->assertJsonFragment(['token_type' => 'bearer']);

        $this->assertTrue((bool) $user->fresh()->is_verified);
        $this->assertDatabaseHas('verification_tokens', [
            'user_id' => $user->id,
            'is_used' => true,
        ]);
    }

    public function test_verify_otp_fails_with_wrong_code(): void
    {
        $user = User::factory()->create(['email' => 'wrong@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id'    => $user->id,
            'otp_code'   => '999999',
            'channel'    => 'Email',
            'expires_at' => Carbon::now()->addMinutes(5),
            'is_used'    => false,
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'email'    => 'wrong@example.com',
            'otp_code' => '000000',
        ])->assertUnprocessable();
    }

    public function test_verify_otp_fails_with_expired_token(): void
    {
        $user = User::factory()->create(['email' => 'expired@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id'    => $user->id,
            'otp_code'   => '123456',
            'channel'    => 'Email',
            'expires_at' => Carbon::now()->subMinutes(1),
            'is_used'    => false,
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'email'    => 'expired@example.com',
            'otp_code' => '123456',
        ])->assertUnprocessable();
    }

    public function test_verify_otp_fails_when_already_used(): void
    {
        $user = User::factory()->create(['email' => 'used@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id'    => $user->id,
            'otp_code'   => '123456',
            'channel'    => 'Email',
            'expires_at' => Carbon::now()->addMinutes(5),
            'is_used'    => true,
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'email'    => 'used@example.com',
            'otp_code' => '123456',
        ])->assertUnprocessable();
    }

    public function test_verify_otp_returns_404_for_unknown_user(): void
    {
        $this->postJson('/api/auth/verify-otp', [
            'email'    => 'ghost@example.com',
            'otp_code' => '123456',
        ])->assertNotFound();
    }

    // ── GET /api/auth/me ──────────────────────────────────────────────────────

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create(['email' => 'me@example.com']);

        $response = $this->getJson('/api/auth/me', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('data.email', 'me@example.com')
            ->assertJsonPath('data.role', 'User')
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'role', 'is_verified']]);
    }

    public function test_me_fails_without_token(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }
}
