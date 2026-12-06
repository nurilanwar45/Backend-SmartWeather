<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\StoreLocationRequest;
use App\Http\Requests\Student\UpdateLocationRequest;
use App\Models\SavedLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $locations = $request->user()
            ->savedLocations()
            ->orderBy('id')
            ->get()
            ->map(fn (SavedLocation $location): array => $this->formatLocation($location));

        return response()->json([
            'data' => $locations->values(),
        ]);
    }

    public function store(StoreLocationRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $location = $request->user()->savedLocations()->create([
            'label' => $validated['label'],
            'type' => $validated['type'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
        ]);

        return response()->json([
            'data' => $this->formatLocation($location),
        ], 201);
    }

    public function update(UpdateLocationRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $location = $request->savedLocation();
        $location->update([
            'label' => $validated['label'],
            'type' => $validated['type'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
        ]);
        $location->refresh();

        return response()->json([
            'data' => $this->formatLocation($location),
        ]);
    }

    /**
     * @return array{id: int, label: string, type: string, latitude: float, longitude: float}
     */
    private function formatLocation(SavedLocation $location): array
    {
        return [
            'id' => $location->id,
            'label' => $location->label,
            'type' => $location->type,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
        ];
    }
}
