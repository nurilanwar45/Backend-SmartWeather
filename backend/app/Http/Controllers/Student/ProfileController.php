<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\UpdateProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;

        if ($profile === null) {
            return response()->json([
                'data' => null,
            ]);
        }

        return response()->json([
            'data' => [
                'transport_mode' => $profile->transport_mode,
                'arrival_buffer_min' => $profile->arrival_buffer_min,
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $profile = $request->user()->profile()->updateOrCreate(
            [],
            [
                'transport_mode' => $validated['transport_mode'],
                'arrival_buffer_min' => $validated['arrival_buffer_min'],
            ]
        );

        return response()->json([
            'data' => [
                'transport_mode' => $profile->transport_mode,
                'arrival_buffer_min' => $profile->arrival_buffer_min,
            ],
        ]);
    }
}
