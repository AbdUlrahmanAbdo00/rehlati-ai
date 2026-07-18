<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_new_user_with_email(): void
    {
        $response = $this->post('/api/auth/register', [
            'email' => 'new@example.com',
            'name' => 'New User',
            'age' => 29,
            'gender' => 'male',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'user_id', 'channel', 'expires_at'])
            ->assertJsonFragment(['channel' => 'Email']);

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'User']);
        $this->assertDatabaseCount('verification_tokens', 1);
    }

    public function test_register_creates_new_user_with_phone(): void
    {
        $response = $this->post('/api/auth/register', [
            'phone_number' => '+963911000001',
            'name' => 'Phone User',
            'age' => 31,
            'gender' => 'female',
        ]);

        $response->assertOk()
            ->assertJsonFragment(['channel' => 'WhatsApp']);

        $this->assertDatabaseHas('users', ['phone_number' => '+963911000001']);
    }

    public function test_register_requires_profile_data_for_new_user(): void
    {
        $this->postJson('/api/auth/register', [
            'email' => 'incomplete@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'age', 'gender']);
    }

    public function test_register_accepts_avatar_upload_for_new_user(): void
    {
        Storage::fake(config('filesystems.default'));

        $avatar = UploadedFile::fake()->createWithContent(
            'avatar.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4////fwAJ+wP7L8jQ8AAAAABJRU5ErkJggg==')
        );

        $this->post('/api/auth/register', [
            'email' => 'avatar@example.com',
            'name' => 'Avatar User',
            'age' => 30,
            'gender' => 'male',
            'avatar' => $avatar,
        ])->assertOk();

        $user = User::where('email', 'avatar@example.com')->firstOrFail();

        $this->assertNotNull($user->avatar_url);
        $this->assertStringContainsString('/storage/users/avatars/', $user->avatar_url);
    }

    public function test_register_requires_explicit_channel_when_email_and_phone_are_both_provided(): void
    {
        $this->postJson('/api/auth/register', [
            'email' => 'dual@example.com',
            'phone_number' => '+963911000002',
            'name' => 'Dual User',
            'age' => 26,
            'gender' => 'female',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['otp_channel']);
    }

    public function test_register_accepts_explicit_email_channel_with_both_contacts(): void
    {
        $this->postJson('/api/auth/register', [
            'email' => 'channel@example.com',
            'phone_number' => '+963911000003',
            'otp_channel' => 'Email',
            'name' => 'Channel User',
            'age' => 26,
            'gender' => 'female',
        ])->assertOk()
            ->assertJsonFragment(['channel' => 'Email']);
    }

    public function test_register_rejects_existing_account(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->postJson('/api/auth/register', [
            'email' => 'existing@example.com',
            'name' => 'Existing User',
            'age' => 33,
            'gender' => 'male',
        ])->assertStatus(409);
    }

    public function test_login_requests_otp_for_existing_user(): void
    {
        User::factory()->create(['email' => 'login@example.com']);

        $this->postJson('/api/auth/login', [
            'email' => 'login@example.com',
        ])->assertOk()
            ->assertJsonFragment(['channel' => 'Email']);
    }

    public function test_login_returns_404_for_unknown_user(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'ghost@example.com',
        ])->assertNotFound();
    }

    public function test_login_requires_explicit_channel_when_email_and_phone_are_both_provided(): void
    {
        User::factory()->create([
            'email' => 'dual-login@example.com',
            'phone_number' => '+963911000010',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'dual-login@example.com',
            'phone_number' => '+963911000010',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['otp_channel']);
    }

    public function test_login_accepts_explicit_whatsapp_channel_when_both_contacts_exist(): void
    {
        User::factory()->create([
            'email' => 'dual-login-2@example.com',
            'phone_number' => '+963911000011',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'dual-login-2@example.com',
            'phone_number' => '+963911000011',
            'otp_channel' => 'WhatsApp',
        ])->assertOk()
            ->assertJsonFragment(['channel' => 'WhatsApp']);
    }

    public function test_verify_otp_returns_jwt_token(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'verify@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id' => $user->id,
            'otp_code' => '123456',
            'channel' => 'Email',
            'expires_at' => Carbon::now()->addMinutes(5),
            'is_used' => false,
        ]);

        $response = $this->postJson('/api/auth/verify-otp', [
            'email' => 'verify@example.com',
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
            'user_id' => $user->id,
            'otp_code' => '999999',
            'channel' => 'Email',
            'expires_at' => Carbon::now()->addMinutes(5),
            'is_used' => false,
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'email' => 'wrong@example.com',
            'otp_code' => '000000',
        ])->assertUnprocessable();
    }

    public function test_verify_otp_fails_with_expired_token(): void
    {
        $user = User::factory()->create(['email' => 'expired@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id' => $user->id,
            'otp_code' => '123456',
            'channel' => 'Email',
            'expires_at' => Carbon::now()->subMinutes(1),
            'is_used' => false,
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'email' => 'expired@example.com',
            'otp_code' => '123456',
        ])->assertUnprocessable();
    }

    public function test_verify_otp_fails_when_already_used(): void
    {
        $user = User::factory()->create(['email' => 'used@example.com']);

        DB::table('verification_tokens')->insert([
            'user_id' => $user->id,
            'otp_code' => '123456',
            'channel' => 'Email',
            'expires_at' => Carbon::now()->addMinutes(5),
            'is_used' => true,
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'email' => 'used@example.com',
            'otp_code' => '123456',
        ])->assertUnprocessable();
    }

    public function test_verify_otp_returns_404_for_unknown_user(): void
    {
        $this->postJson('/api/auth/verify-otp', [
            'email' => 'ghost@example.com',
            'otp_code' => '123456',
        ])->assertNotFound();
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create(['email' => 'me@example.com']);

        $response = $this->getJson('/api/auth/me', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('data.email', 'me@example.com')
            ->assertJsonPath('data.role', 'User')
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'phone_number', 'age', 'gender', 'avatar_url', 'role', 'is_verified']]);
    }

    public function test_me_fails_without_token(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }
}
