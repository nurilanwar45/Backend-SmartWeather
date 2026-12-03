<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MeTest extends TestCase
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

    public function test_it_returns_authenticated_user_with_valid_bearer_token(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame(
            'smartweather_testing',
            DB::selectOne('select current_database() as database')->database
        );

        $user = User::factory()->create([
            'name' => 'Mahasiswa Aktif',
            'email' => 'mahasiswa.aktif@example.com',
        ]);

        $token = $user->createToken(
            'Android Pixel',
            ['*'],
            now()->addDays(7)
        );

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => 'Mahasiswa Aktif',
                    'email' => 'mahasiswa.aktif@example.com',
                ],
            ]);
    }

    public function test_it_rejects_request_without_token(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_it_rejects_invalid_token(): void
    {
        $this->withToken('999|token-tidak-valid')
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_it_rejects_expired_token(): void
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
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->travelBack();
    }
}
