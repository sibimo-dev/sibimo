<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffAssignment;
use App\Models\StaffPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SignerController extends Controller
{
    public function index(): JsonResponse
    {
        $signers = StaffPerson::query()
            ->whereHas('assignments', fn ($query) => $query->active()->where('is_signer', true))
            ->with(['assignments' => fn ($query) => $query->active()->where('is_signer', true)->orderByDesc('start_date')])
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data pejabat penandatangan berhasil diambil.',
            'data' => $signers,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'position' => ['required', 'string', 'max:100'],
        ]);

        $person = StaffPerson::query()->firstOrCreate(['name' => $validated['name']]);
        $assignment = StaffAssignment::query()->active()
            ->where('staff_id', $person->id)
            ->where('position', $validated['position'])
            ->first();
        $assignment ??= StaffAssignment::query()->create([
            'staff_id' => $person->id,
            'position' => $validated['position'],
            'start_date' => today()->toDateString(),
        ]);
        $assignment->update(['is_signer' => true]);
        $signer = $person->load(['assignments' => fn ($query) => $query->active()->where('is_signer', true)]);

        return response()->json([
            'success' => true,
            'message' => 'Pejabat penandatangan berhasil ditambahkan.',
            'data' => $signer,
        ], 201);
    }

    public function update(Request $request, int $signer_id): JsonResponse
    {
        $signer = StaffPerson::query()
            ->whereHas('assignments', fn ($query) => $query->active()->where('is_signer', true))
            ->with(['assignments' => fn ($query) => $query->active()->where('is_signer', true)])
            ->findOrFail($signer_id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'position' => ['sometimes', 'required', 'string', 'max:100'],
        ]);

        if (array_key_exists('name', $validated)) {
            $signer->update(['name' => $validated['name']]);
        }
        if (array_key_exists('position', $validated)) {
            $signer->assignments->each(fn (StaffAssignment $assignment) => $assignment->update(['position' => $validated['position']]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Pejabat penandatangan berhasil diperbarui.',
            'data' => $signer,
        ]);
    }

    public function destroy(int $signer_id): JsonResponse
    {
        $signer = StaffPerson::query()
            ->whereHas('assignments', fn ($query) => $query->active()->where('is_signer', true))
            ->findOrFail($signer_id);
        $signer->assignments()->active()->where('is_signer', true)->update(['is_signer' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Pejabat penandatangan berhasil dihapus.',
        ]);
    }
}
