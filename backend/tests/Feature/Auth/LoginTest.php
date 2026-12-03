<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $driver = DB::getDriverName();
        $database = DB::selectOne(
            'select current_database() as database'
        )->database;

        if ($driver !== 'pgsql' || $database !== 'smartweather_testing') {
            throw new \RuntimeException(
                'Test dihentikan: koneksi harus pgsql dan database harus smartweather_testing.'
            );
        }
    }

    public function test_it_logs_in_with_valid_credentials_and_issues_a_seven_day_bearer_token(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame(
            'smartweather_testing',
            DB::selectOne('select current_database() as database')->database
        );

        $this->freezeSecond();

        $user = User::factory()->create([
            'name' => 'Mahasiswa Login',
            'email' => 'mahasiswa.login@example.com',
            'password' => Hash::make('LatihanSmart123!'),
        ]);

        $expectedExpiresAt = now()->addDays(7);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'mahasiswa.login@example.com',
            'password' => 'LatihanSmart123!',
            'device_name' => 'Android Pixel',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Login berhasil.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', 'Mahasiswa Login')
            ->assertJsonPath('data.user.email', 'mahasiswa.login@example.com')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_at', $expectedExpiresAt->toIso8601String())
            ->assertJsonMissingPath('data.user.password');

        $accessToken = $response->json('data.access_token');

        $this->assertIsString($accessToken);
        $this->assertStringContainsString('|', $accessToken);

        [$tokenId, $plainTextToken] = explode('|', $accessToken, 2);

        $storedToken = PersonalAccessToken::findOrFail((int) $tokenId);

        $this->assertSame($user->id, $storedToken->tokenable_id);
        $this->assertSame(User::class, $storedToken->tokenable_type);
        $this->assertSame('Android Pixel', $storedToken->name);
        $this->assertNotSame($plainTextToken, $storedToken->token);
        $this->assertTrue(hash_equals($storedToken->token, hash('sha256', $plainTextToken)));
        $this->assertTrue(PersonalAccessToken::findToken($accessToken)?->is($storedToken));
        $this->assertNotNull($storedToken->expires_at);
        $this->assertTrue($storedToken->expires_at->equalTo($expectedExpiresAt));
    }

    public function test_it_rejects_wrong_password_without_creating_a_token(): void
    {
        User::factory()->create([
            'email' => 'mahasiswa.login@example.com',
            'password' => Hash::make('LatihanSmart123!'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'mahasiswa.login@example.com',
            'password' => 'PasswordSalah123!',
            'device_name' => 'Android Pixel',
        ])
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Email atau password salah.',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_it_returns_the_same_unauthorized_message_for_unregistered_email(): void
    {
        User::factory()->create([
            'email' => 'terdaftar@example.com',
            'password' => Hash::make('LatihanSmart123!'),
        ]);

        $wrongPasswordResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'terdaftar@example.com',
            'password' => 'PasswordSalah123!',
            'device_name' => 'Android Pixel',
        ])->assertUnauthorized();

        $unregisteredEmailResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'tidak.terdaftar@example.com',
            'password' => 'LatihanSmart123!',
            'device_name' => 'Android Pixel',
        ])
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Email atau password salah.',
            ]);

        $this->assertSame(
            $wrongPasswordResponse->json('message'),
            $unregisteredEmailResponse->json('message')
        );

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_it_validates_required_login_fields(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => '',
            'password' => '',
            'device_name' => '',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'device_name']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_it_limits_login_requests_per_ip(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'tidak.terdaftar@example.com',
                'password' => 'PasswordSalah123!',
                'device_name' => 'Android Pixel',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'tidak.terdaftar@example.com',
            'password' => 'PasswordSalah123!',
            'device_name' => 'Android Pixel',
        ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }
}
