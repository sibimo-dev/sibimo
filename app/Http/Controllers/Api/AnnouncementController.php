<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    /** Admin: semua pengumuman (termasuk yang kedaluwarsa / terjadwal). */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Announcement::orderByDesc('created_at')->get(),
        ]);
    }

    /** Publik: hanya pengumuman yang sedang berlaku, untuk ticker. */
    public function active(): JsonResponse
    {
        return response()->json([
            'data' => Announcement::active()
                ->orderByDesc('created_at')
                ->get(['announcement_id', 'content']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $announcement = Announcement::create($this->validated($request));

        return response()->json(['data' => $announcement], 201);
    }

    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $announcement->update($this->validated($request));

        return response()->json(['data' => $announcement->fresh()]);
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        $announcement->delete();

        return response()->json(['message' => 'Pengumuman dihapus.']);
    }

    private function validated(Request $request): array
    {
        $dated = fn () => ! $request->boolean('is_permanent');

        $data = $request->validate([
            'content'      => ['required', 'string', 'max:255'],
            'is_permanent' => ['required', 'boolean'],
            'start_date'   => ['nullable', Rule::requiredIf($dated), 'date'],
            'end_date'     => ['nullable', Rule::requiredIf($dated), 'date', 'after_or_equal:start_date'],
        ]);

        if ($data['is_permanent']) {
            $data['start_date'] = null;
            $data['end_date'] = null;
        }

        return $data;
    }
}