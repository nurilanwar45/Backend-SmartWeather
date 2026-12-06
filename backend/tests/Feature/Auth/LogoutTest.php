<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LogoutTest extends TestCase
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

    public function test_it_revokes_only_the_current_access_token_on_logout(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame(
            'smartweather_testing',
            DB::selectOne('select current_database() as database')->database
        );

        $user = User::factory()->create([
            'name' => 'Mahasiswa Logout',
            'email' => 'mahasiswa.logout@example.com',
        ]);

        $tokenA = $user->createToken(
            'Android Pixel',
            ['*'],
            now()->addDays(7)
        );
        $tokenB = $user->createToken(
            'Browser Laptop',
            ['*'],
            now()->addDays(7)
        );

        $this->withToken($tokenA->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertExactJson([
                'message' => 'Logout berhasil.',
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $tokenA->accessToken->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $tokenB->accessToken->id,
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        app('auth')->forgetGuards();

        $this->withToken($tokenA->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        app('auth')->forgetGuards();

        $this->withToken($tokenB->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_it_rejects_logout_without_token(): void
    {
        $this->postJson('/api/v1/auth/logout')
            ->assertUnauthorized();
    }

    public function test_it_rejects_logout_with_invalid_token(): void
    {
        $this->withToken('999|token-tidak-valid')
            ->postJson('/api/v1/auth/logout')
            ->assertUnauthorized();
    }

    public function test_it_rejects_logout_with_expired_token(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken(
            'Android Pixel',
            ['*'],
            now()->addDays(7)
        );

        $this->travel(7)->days();
        $this->travel(1)->seconds();

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->travelBack();
    }
}
