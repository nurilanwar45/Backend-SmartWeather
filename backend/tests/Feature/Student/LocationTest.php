<?php

namespace Tests\Feature\Student;

use App\Models\SavedLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocationTest extends TestCase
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

    public function test_it_returns_empty_list_when_user_has_no_saved_locations(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame(
            'smartweather_testing',
            DB::selectOne('select current_database() as database')->database
        );

        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/student/locations')
            ->assertOk()
            ->assertExactJson([
                'data' => [],
            ]);
    }

    public function test_it_stores_origin_and_campus_locations_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $originResponse = $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Rumah',
                'type' => 'origin',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ]);

        $originResponse->assertCreated();
        $originId = $originResponse->json('data.id');

        $originResponse->assertExactJson([
            'data' => [
                'id' => $originId,
                'label' => 'Rumah',
                'type' => 'origin',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ],
        ]);
        $this->assertIsFloat($originResponse->json('data.latitude'));
        $this->assertIsFloat($originResponse->json('data.longitude'));

        $campusResponse = $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Kampus Tembalang',
                'type' => 'campus',
                'latitude' => -7.05,
                'longitude' => 110.44,
            ]);

        $campusResponse->assertCreated();
        $campusId = $campusResponse->json('data.id');

        $secondOriginResponse = $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Kos',
                'type' => 'origin',
                'latitude' => -7.01,
                'longitude' => 110.43,
            ]);

        $secondOriginResponse->assertCreated();
        $secondOriginId = $secondOriginResponse->json('data.id');

        $this->assertDatabaseCount('saved_locations', 3);
        $this->assertDatabaseHas('saved_locations', [
            'id' => $originId,
            'user_id' => $user->id,
            'label' => 'Rumah',
            'type' => 'origin',
        ]);
        $this->assertDatabaseHas('saved_locations', [
            'id' => $campusId,
            'user_id' => $user->id,
            'label' => 'Kampus Tembalang',
            'type' => 'campus',
        ]);

        $savedLocation = SavedLocation::findOrFail($originId);
        $this->assertTrue($savedLocation->user->is($user));
        $this->assertCount(3, $user->savedLocations);

        $listResponse = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/student/locations');

        $listResponse
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'id' => $originId,
                        'label' => 'Rumah',
                        'type' => 'origin',
                        'latitude' => -6.99,
                        'longitude' => 110.42,
                    ],
                    [
                        'id' => $campusId,
                        'label' => 'Kampus Tembalang',
                        'type' => 'campus',
                        'latitude' => -7.05,
                        'longitude' => 110.44,
                    ],
                    [
                        'id' => $secondOriginId,
                        'label' => 'Kos',
                        'type' => 'origin',
                        'latitude' => -7.01,
                        'longitude' => 110.43,
                    ],
                ],
            ]);
    }

    public function test_it_accepts_zero_coordinates_as_valid_values(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $storeResponse = $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Titik Nol',
                'type' => 'origin',
                'latitude' => 0,
                'longitude' => 0,
            ]);

        $storeResponse->assertCreated();
        $locationId = $storeResponse->json('data.id');

        $storeResponse->assertExactJson([
            'data' => [
                'id' => $locationId,
                'label' => 'Titik Nol',
                'type' => 'origin',
                'latitude' => 0,
                'longitude' => 0,
            ],
        ]);
        $this->assertFalse(is_string($storeResponse->json('data.latitude')));
        $this->assertFalse(is_string($storeResponse->json('data.longitude')));

        $listResponse = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/student/locations');

        $listResponse
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'id' => $locationId,
                        'label' => 'Titik Nol',
                        'type' => 'origin',
                        'latitude' => 0,
                        'longitude' => 0,
                    ],
                ],
            ]);
    }

    public function test_it_returns_only_authenticated_users_locations_ordered_by_id(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $locationA1 = $userA->savedLocations()->create([
            'label' => 'Rumah A',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ]);
        $locationB1 = $userB->savedLocations()->create([
            'label' => 'Kampus B',
            'type' => 'campus',
            'latitude' => -7.05,
            'longitude' => 110.44,
        ]);
        $locationA2 = $userA->savedLocations()->create([
            'label' => 'Kampus A',
            'type' => 'campus',
            'latitude' => -7.02,
            'longitude' => 110.45,
        ]);

        $tokenA = $userA->createToken('Device A', ['*'], now()->addDays(7));
        $tokenB = $userB->createToken('Device B', ['*'], now()->addDays(7));

        $this->withToken($tokenA->plainTextToken)
            ->getJson('/api/v1/student/locations')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'id' => $locationA1->id,
                        'label' => 'Rumah A',
                        'type' => 'origin',
                        'latitude' => -6.99,
                        'longitude' => 110.42,
                    ],
                    [
                        'id' => $locationA2->id,
                        'label' => 'Kampus A',
                        'type' => 'campus',
                        'latitude' => -7.02,
                        'longitude' => 110.45,
                    ],
                ],
            ]);

        app('auth')->forgetGuards();

        $this->withToken($tokenB->plainTextToken)
            ->getJson('/api/v1/student/locations')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'id' => $locationB1->id,
                        'label' => 'Kampus B',
                        'type' => 'campus',
                        'latitude' => -7.05,
                        'longitude' => 110.44,
                    ],
                ],
            ]);
    }

    public function test_it_rejects_empty_required_fields_and_whitespace_only_label(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label', 'type', 'latitude', 'longitude']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => '   ',
                'type' => 'origin',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => str_repeat('a', 101),
                'type' => 'origin',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label']);

        $this->assertDatabaseCount('saved_locations', 0);
    }

    public function test_it_rejects_invalid_type_and_out_of_range_coordinates(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Tujuan',
                'type' => 'destination',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Lintang Kurang',
                'type' => 'origin',
                'latitude' => -90.0001,
                'longitude' => 110.42,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Lintang Lebih',
                'type' => 'origin',
                'latitude' => 90.0001,
                'longitude' => 110.42,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Bujur Kurang',
                'type' => 'campus',
                'latitude' => -6.99,
                'longitude' => -180.0001,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'label' => 'Bujur Lebih',
                'type' => 'campus',
                'latitude' => -6.99,
                'longitude' => 180.0001,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        $this->assertDatabaseCount('saved_locations', 0);
    }

    public function test_it_rejects_payload_containing_user_id_without_creating_row(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $tokenA = $userA->createToken('Device A', ['*'], now()->addDays(7));

        $this->withToken($tokenA->plainTextToken)
            ->postJson('/api/v1/student/locations', [
                'user_id' => $userB->id,
                'label' => 'Rumah',
                'type' => 'origin',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseCount('saved_locations', 0);
    }

    public function test_it_rejects_unauthenticated_requests(): void
    {
        $this->getJson('/api/v1/student/locations')
            ->assertUnauthorized();

        $this->postJson('/api/v1/student/locations', [
            'label' => 'Rumah',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ])
            ->assertUnauthorized();

        $this->putJson('/api/v1/student/locations/1', [
            'label' => 'Kampus Utama',
            'type' => 'campus',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ])
            ->assertUnauthorized();
    }

    public function test_it_updates_owners_location_preserving_id_and_database_precision(): void
    {
        $user = User::factory()->create();
        $location = $user->savedLocations()->create([
            'label' => 'Rumah',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ]);

        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $response = $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => 'Kampus Utama',
                'type' => 'campus',
                'latitude' => -6.9912345678,
                'longitude' => 110.4212345678,
            ]);

        $response
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $location->id,
                    'label' => 'Kampus Utama',
                    'type' => 'campus',
                    'latitude' => -6.9912346,
                    'longitude' => 110.4212346,
                ],
            ]);

        $this->assertDatabaseCount('saved_locations', 1);
        $this->assertDatabaseHas('saved_locations', [
            'id' => $location->id,
            'user_id' => $user->id,
            'label' => 'Kampus Utama',
            'type' => 'campus',
            'latitude' => -6.9912346,
            'longitude' => 110.4212346,
        ]);
    }

    public function test_it_accepts_zero_coordinates_when_updating_location(): void
    {
        $user = User::factory()->create();
        $location = $user->savedLocations()->create([
            'label' => 'Rumah',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ]);

        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $response = $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => 'Titik Nol',
                'type' => 'campus',
                'latitude' => 0,
                'longitude' => 0,
            ]);

        $response
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $location->id,
                    'label' => 'Titik Nol',
                    'type' => 'campus',
                    'latitude' => 0,
                    'longitude' => 0,
                ],
            ]);
        $this->assertFalse(is_string($response->json('data.latitude')));
        $this->assertFalse(is_string($response->json('data.longitude')));
    }

    public function test_it_returns_not_found_when_another_user_attempts_to_update_location(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $location = $owner->savedLocations()->create([
            'label' => 'Rumah Pemilik',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ]);

        $otherToken = $otherUser->createToken('Other Device', ['*'], now()->addDays(7));

        $this->withToken($otherToken->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => 'Diubah Orang Lain',
                'type' => 'campus',
                'latitude' => -7.05,
                'longitude' => 110.44,
            ])
            ->assertNotFound();

        app('auth')->forgetGuards();

        $this->withToken($otherToken->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => '   ',
                'type' => 'invalid',
                'latitude' => 120,
                'longitude' => -200,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('saved_locations', [
            'id' => $location->id,
            'user_id' => $owner->id,
            'label' => 'Rumah Pemilik',
            'type' => 'origin',
        ]);
    }

    public function test_it_returns_not_found_when_updating_missing_location(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->putJson('/api/v1/student/locations/99999', [
                'label' => 'Kampus Utama',
                'type' => 'campus',
                'latitude' => -6.99,
                'longitude' => 110.42,
            ])
            ->assertNotFound();
    }

    public function test_it_rejects_invalid_payload_when_updating_own_location(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $location = $user->savedLocations()->create([
            'label' => 'Rumah Awal',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ]);

        $token = $user->createToken('Android Pixel', ['*'], now()->addDays(7));

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label', 'type', 'latitude', 'longitude']);

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => '   ',
                'type' => 'campus',
                'latitude' => -7.05,
                'longitude' => 110.44,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label']);

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => 'Kampus',
                'type' => 'destination',
                'latitude' => -7.05,
                'longitude' => 110.44,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'label' => 'Kampus',
                'type' => 'campus',
                'latitude' => 90.0001,
                'longitude' => -180.0001,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/student/locations/{$location->id}", [
                'user_id' => $otherUser->id,
                'label' => 'Kampus',
                'type' => 'campus',
                'latitude' => -7.05,
                'longitude' => 110.44,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseHas('saved_locations', [
            'id' => $location->id,
            'user_id' => $user->id,
            'label' => 'Rumah Awal',
            'type' => 'origin',
            'latitude' => -6.99,
            'longitude' => 110.42,
        ]);
    }
}
