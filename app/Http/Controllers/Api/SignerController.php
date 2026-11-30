<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffAssignment;
use App\Models\StaffPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SignerController extends Controller
{
    public function index(): JsonResponse
    {
        $signers = StaffAssignment::query()
            ->active()
            ->where('is_signer', true)
            ->with('person:id,name,signature_image')
            ->orderByDesc('start_date')
            ->get()
            ->filter(fn (StaffAssignment $assignment) => $assignment->person !== null)
            ->unique('staff_id')
            ->map(fn (StaffAssignment $assignment) => [
                'staff_id' => (int) $assignment->staff_id,
                'name' => $assignment->person->name,
                'position' => $assignment->position,
                'signature_image' => $assignment->person->signature_image,
            ])
            ->values();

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

        $signer = DB::transaction(function () use ($validated) {
            $person = StaffPerson::create(['name' => $validated['name']]);
            $assignment = StaffAssignment::create([
                'staff_id' => $person->id,
                'position' => $validated['position'],
                'start_date' => today()->toDateString(),
                'is_signer' => true,
            ]);

            return [
                'staff_id' => (int) $person->id,
                'name' => $person->name,
                'position' => $assignment->position,
                'signature_image' => $person->signature_image,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Pejabat penandatangan berhasil ditambahkan.',
            'data' => $signer,
        ], 201);
    }

    public function update(Request $request, int $signer_id): JsonResponse
    {
        $person = StaffPerson::findOrFail($signer_id);
        $assignment = StaffAssignment::query()
            ->active()
            ->where('staff_id', $signer_id)
            ->where('is_signer', true)
            ->orderByDesc('start_date')
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'position' => ['sometimes', 'required', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($person, $assignment, $validated) {
            if (array_key_exists('name', $validated)) {
                $person->update(['name' => $validated['name']]);
            }
            if (array_key_exists('position', $validated)) {
                $assignment->update(['position' => $validated['position']]);
            }
        });

        $signer = [
            'staff_id' => (int) $person->id,
            'name' => $validated['name'] ?? $person->name,
            'position' => $validated['position'] ?? $assignment->position,
            'signature_image' => $person->signature_image,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Pejabat penandatangan berhasil diperbarui.',
            'data' => $signer,
        ]);
    }

    public function destroy(int $signer_id): JsonResponse
    {
        StaffAssignment::query()
            ->active()
            ->where('staff_id', $signer_id)
            ->where('is_signer', true)
            ->update(['is_signer' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Pejabat penandatangan berhasil dihapus.',
        ]);
    }
}
