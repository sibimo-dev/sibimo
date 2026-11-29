<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffPerson;
use Illuminate\Http\JsonResponse;

class StaffController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Data staff berhasil diambil.',
            'data' => StaffPerson::query()
                ->whereHas('assignments', fn ($query) => $query->active())
                ->with(['assignments' => fn ($query) => $query->active()->orderByDesc('start_date')])
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }
}
