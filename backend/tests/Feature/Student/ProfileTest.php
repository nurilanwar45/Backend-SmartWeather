<?php

namespace Tests\Feature\Student;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileTest extends TestCase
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

    public function test_it_returns_null_when_profile_does_not_exist(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame(
            'smartweather_testing',
            DB::selectOne('select current_database() as database')->database
        );

        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/student/profile')
            ->assertOk()
            ->assertExactJson([
                'data' => null,
            ]);
    }

    public function test_it_creates_and_reads_authenticated_users_profile(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'motorcycle',
                'arrival_buffer_min' => 15,
            ])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'transport_mode' => 'motorcycle',
                    'arrival_buffer_min' => 15,
                ],
            ]);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'transport_mode' => 'motorcycle',
            'arrival_buffer_min' => 15,
        ]);

        $profile = UserProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($profile->user->is($user));

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/student/profile')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'transport_mode' => 'motorcycle',
                    'arrival_buffer_min' => 15,
                ],
            ]);
    }

    public function test_it_updates_existing_profile_without_creating_duplicate_rows(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'transport_mode' => 'walking',
            'arrival_buffer_min' => 10,
        ]);

        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'public_transport',
                'arrival_buffer_min' => 30,
            ])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'transport_mode' => 'public_transport',
                    'arrival_buffer_min' => 30,
                ],
            ]);

        $this->assertDatabaseCount('user_profiles', 1);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'transport_mode' => 'public_transport',
            'arrival_buffer_min' => 30,
        ]);
    }

    public function test_it_rejects_invalid_transport_mode_and_invalid_arrival_buffer(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'airplane',
                'arrival_buffer_min' => 15,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transport_mode']);

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'car',
                'arrival_buffer_min' => -1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['arrival_buffer_min']);

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'bicycle',
                'arrival_buffer_min' => 121,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['arrival_buffer_min']);

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'walking',
                'arrival_buffer_min' => 15.5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['arrival_buffer_min']);

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'walking',
                'arrival_buffer_min' => 'lima belas',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['arrival_buffer_min']);

        $this->assertDatabaseCount('user_profiles', 0);
    }

    public function test_it_rejects_unauthenticated_requests(): void
    {
        $this->getJson('/api/v1/student/profile')
            ->assertUnauthorized();

        $this->putJson('/api/v1/student/profile', [
            'transport_mode' => 'motorcycle',
            'arrival_buffer_min' => 15,
        ])
            ->assertUnauthorized();
    }

    public function test_it_isolates_profiles_between_users(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $userB->profile()->create([
            'transport_mode' => 'car',
            'arrival_buffer_min' => 25,
        ]);

        $tokenA = $userA->createToken('Device A', ['*'], now()->addDays(7));
        $tokenB = $userB->createToken('Device B', ['*'], now()->addDays(7));

        $this->withToken($tokenA->plainTextToken)
            ->getJson('/api/v1/student/profile')
            ->assertOk()
            ->assertExactJson([
                'data' => null,
            ]);

        app('auth')->forgetGuards();

        $this->withToken($tokenA->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'transport_mode' => 'bicycle',
                'arrival_buffer_min' => 10,
            ])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'transport_mode' => 'bicycle',
                    'arrival_buffer_min' => 10,
                ],
            ]);

        app('auth')->forgetGuards();

        $this->withToken($tokenB->plainTextToken)
            ->getJson('/api/v1/student/profile')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'transport_mode' => 'car',
                    'arrival_buffer_min' => 25,
                ],
            ]);

        $this->assertDatabaseCount('user_profiles', 2);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $userB->id,
            'transport_mode' => 'car',
            'arrival_buffer_min' => 25,
        ]);
    }

    public function test_it_rejects_payload_containing_user_id(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $userB->profile()->create([
            'transport_mode' => 'walking',
            'arrival_buffer_min' => 10,
        ]);

        $tokenA = $userA->createToken('Device A', ['*'], now()->addDays(7));

        $this->withToken($tokenA->plainTextToken)
            ->putJson('/api/v1/student/profile', [
                'user_id' => $userB->id,
                'transport_mode' => 'motorcycle',
                'arrival_buffer_min' => 20,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseMissing('user_profiles', [
            'user_id' => $userA->id,
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $userB->id,
            'transport_mode' => 'walking',
            'arrival_buffer_min' => 10,
        ]);
        $this->assertDatabaseCount('user_profiles', 1);
    }
}
