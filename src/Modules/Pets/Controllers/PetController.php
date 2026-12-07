<?php

namespace Modules\Pets\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pets\Models\Pet;
use Modules\Pets\Models\PetMilestone;

class PetController
{
    public function index(Request $request): JsonResponse
    {
        $pets = Pet::with('milestones')
            ->where('owner_user_id', $request->user()->id)
            ->orderBy('created_at')
            ->get()
            ->map(fn (Pet $pet) => $this->serializePet($pet));

        return response()->json(['data' => $pets]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'species_slug' => ['required', 'exists:species_taxonomy,slug'],
            'breed_text' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'gender_optional' => ['nullable', 'string', 'max:24'],
            'bio' => ['nullable', 'string', 'max:250'],
            'avatar_key' => ['nullable', 'string', 'max:255'],
            'visibility' => ['sometimes', 'in:public,followers_only,private'],
        ]);

        if (isset($validated['avatar_key'])) {
            $validated['avatar_key'] = $this->normalizeAvatarStorage($validated['avatar_key']);
        }

        $pet = Pet::create([
            ...$validated,
            'owner_user_id' => $request->user()->id,
            'visibility' => $validated['visibility'] ?? 'public',
        ]);

        return response()->json($this->serializePet($pet), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $pet = Pet::with('milestones')->findOrFail($id);
        $viewerId = $request->user()?->id;

        if ($pet->visibility === 'private' && $pet->owner_user_id !== $viewerId) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'This pet profile is private.',
            ], 403);
        }

        return response()->json($this->serializePet($pet));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $pet = Pet::findOrFail($id);
        if ($pet->owner_user_id !== $request->user()->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You can only edit pets owned by your account.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:1', 'max:60'],
            'species_slug' => ['sometimes', 'exists:species_taxonomy,slug'],
            'breed_text' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'gender_optional' => ['nullable', 'string', 'max:24'],
            'bio' => ['nullable', 'string', 'max:250'],
            'avatar_key' => ['nullable', 'string', 'max:255'],
            'visibility' => ['sometimes', 'in:public,followers_only,private'],
        ]);

        if (isset($validated['avatar_key'])) {
            $validated['avatar_key'] = $this->normalizeAvatarStorage($validated['avatar_key']);
        }

        $pet->fill($validated)->save();

        return response()->json($this->serializePet($pet));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $pet = Pet::findOrFail($id);
        if ($pet->owner_user_id !== $request->user()->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You can only delete pets owned by your account.',
            ], 403);
        }

        $pet->delete();

        return response()->json(['status' => 'deleted']);
    }

    public function addMilestone(Request $request, string $id): JsonResponse
    {
        $pet = Pet::findOrFail($id);
        if ($pet->owner_user_id !== $request->user()->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You can only add milestones to your own pets.',
            ], 403);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:120'],
            'event_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $milestone = PetMilestone::create([
            ...$validated,
            'pet_id' => $pet->id,
        ]);

        return response()->json($milestone, 201);
    }

    private function normalizeAvatarStorage(?string $avatarKey): ?string
    {
        if ($avatarKey === null || $avatarKey === '') {
            return null;
        }
        if (preg_match('#^https?://[^/]+(/api/v1/media/[^/]+/file)$#', $avatarKey, $m) === 1) {
            return $m[1];
        }

        return $avatarKey;
    }

    private function serializePet(Pet $pet): array
    {
        $data = $pet->toArray();
        if (is_string($data['avatar_key'] ?? null) && str_starts_with($data['avatar_key'], '/api/')) {
            $data['avatar_key'] = url($data['avatar_key']);
        }

        return $data;
    }
}
