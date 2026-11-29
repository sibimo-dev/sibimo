<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SQLite needs foreign-key checks disabled while reference tables are rebuilt.
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('staff')) {
            return;
        }

        $legacyRows = DB::table('staff')->orderBy('staff_id')->get();
        $regionHeads = DB::table('regions')->whereNotNull('head_staff_id')->get(['region_id', 'head_staff_id']);
        $regionByLegacyId = $regionHeads->keyBy('head_staff_id');
        $legacyToPerson = [];

        // Lengkapi data baru dan petakan ID lama ke staffs.id. Pencocokan memakai
        // nama + jabatan aktif; ID lama hanya dipakai jika juga cocok secara data.
        foreach ($legacyRows as $legacy) {
            $personId = $this->findPersonId($legacy, $regionByLegacyId->get($legacy->staff_id));

            if (! $personId) {
                $personId = DB::table('staffs')->insertGetId([
                    'name' => $legacy->name,
                    'photo' => $legacy->photo,
                    'signature_image' => $legacy->signature_image,
                    'created_at' => $legacy->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            } else {
                $person = DB::table('staffs')->where('id', $personId)->first();
                $updates = ['deleted_at' => null];
                if (blank($person->photo) && filled($legacy->photo)) $updates['photo'] = $legacy->photo;
                if (blank($person->signature_image) && filled($legacy->signature_image)) $updates['signature_image'] = $legacy->signature_image;
                if ($updates) DB::table('staffs')->where('id', $personId)->update($updates + ['updated_at' => now()]);
            }

            $assignment = DB::table('staff_assignments')
                ->where('staff_id', $personId)
                ->orderByRaw('CASE WHEN end_date IS NULL OR end_date >= ? THEN 0 ELSE 1 END', [today()->toDateString()])
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get()
                ->first(fn (object $candidate): bool =>
                    $this->normalizePosition($candidate->position) === $this->normalizePosition($legacy->position)
                );

            // Data lama dapat menyebut "Dukuh Krebet", sedangkan assignment
            // kanonis menyimpan "Dukuh I Krebet". Jika orang tersebut hanya
            // memiliki satu penugasan Dukuh aktif, gunakan assignment itu.
            if (! $assignment && preg_match('/^dukuh\b/i', trim((string) $legacy->position))) {
                $activeDukuhAssignments = DB::table('staff_assignments')
                    ->where('staff_id', $personId)
                    ->where('position', 'like', 'Dukuh%')
                    ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', today()->toDateString()))
                    ->orderByDesc('start_date')
                    ->orderByDesc('id')
                    ->get();

                if ($activeDukuhAssignments->count() === 1) {
                    $assignment = $activeDukuhAssignments->first();
                }
            }

            if (! $assignment) {
                $assignmentId = DB::table('staff_assignments')->insertGetId([
                    'staff_id' => $personId,
                    'position' => $legacy->position,
                    'description' => $legacy->description,
                    'is_signer' => (bool) $legacy->is_signer,
                    'start_date' => $legacy->start_year ? sprintf('%04d-01-01', $legacy->start_year) : null,
                    'end_date' => $legacy->end_year ? sprintf('%04d-12-31', $legacy->end_year) : null,
                    'created_at' => $legacy->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            } else {
                $assignmentId = $assignment->id;
                if ($legacy->is_signer && ! $assignment->is_signer) {
                    DB::table('staff_assignments')->where('id', $assignmentId)->update([
                        'is_signer' => true,
                        'updated_at' => now(),
                    ]);
                }
            }

            $legacyToPerson[(int) $legacy->staff_id] = (int) $personId;
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            $typeRows = $this->mappedRows('letter_types', 'signer_id', $legacyToPerson);
            $requestRows = $this->mappedRows('letter_requests', 'authorized_by_signer_id', $legacyToPerson);
            $regionRows = $this->mappedRows('regions', 'head_staff_id', $legacyToPerson);
            $this->rebuildSqliteReferenceTables($typeRows, $requestRows, $regionRows, 'staffs');
            Schema::drop('staff');
            return;
        }

        Schema::table('letter_types', fn (Blueprint $table) => $table->dropForeign('letter_types_signer_id_foreign'));
        Schema::table('letter_requests', fn (Blueprint $table) => $table->dropForeign('letter_requests_authorized_by_signer_id_foreign'));
        Schema::table('regions', fn (Blueprint $table) => $table->dropForeign('regions_head_staff_id_foreign'));

        $this->rewriteIds('letter_types', 'signer_id', $legacyToPerson);
        $this->rewriteIds('letter_requests', 'authorized_by_signer_id', $legacyToPerson);
        $this->rewriteIds('regions', 'head_staff_id', $legacyToPerson);

        Schema::table('letter_types', function (Blueprint $table): void {
            $table->foreign('signer_id')->references('id')->on('staffs')->nullOnDelete();
        });
        Schema::table('letter_requests', function (Blueprint $table): void {
            $table->foreign('authorized_by_signer_id')->references('id')->on('staffs');
        });
        Schema::table('regions', function (Blueprint $table): void {
            $table->foreign('head_staff_id')->references('id')->on('staffs')->nullOnDelete();
        });

        Schema::drop('staff');
    }

    private function findPersonId(object $legacy, ?object $regionHead): ?int
    {
        $name = mb_strtolower(trim((string) $legacy->name));
        $position = mb_strtolower(trim((string) $legacy->position));
        $matches = DB::table('staffs')
            ->whereRaw('LOWER(TRIM(name)) = ?', [$name])
            ->pluck('id');

        if ($matches->isNotEmpty()) {
            $matchingAssignment = DB::table('staff_assignments')
                ->whereIn('staff_id', $matches)
                ->whereRaw('LOWER(TRIM(position)) = ?', [$position])
                ->orderByRaw('CASE WHEN end_date IS NULL OR end_date >= ? THEN 0 ELSE 1 END', [today()->toDateString()])
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->first();

            if ($matchingAssignment) return (int) $matchingAssignment->staff_id;
            if ($matches->count() === 1) return (int) $matches->first();
        }

        if ($regionHead) {
            $byRegion = DB::table('staff_assignments')
                ->where('padukuhan_id', $regionHead->region_id)
                ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', today()->toDateString()))
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->first(['staff_id']);
            if ($byRegion) return (int) $byRegion->staff_id;
        }

        // Nama di tabel lama mungkin sudah tertinggal setelah pejabat diganti.
        // Posisi unik yang masih aktif memberi jalur pemetaan tanpa menebak ID.
        $byPosition = DB::table('staff_assignments')
            ->whereRaw('LOWER(TRIM(position)) = ?', [$position])
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', today()->toDateString()))
            ->orderByDesc('is_signer')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get(['staff_id', 'is_signer']);

        $sameRole = (bool) $legacy->is_signer
            ? $byPosition->where('is_signer', true)->pluck('staff_id')->unique()
            : collect();
        if ($sameRole->count() === 1) return (int) $sameRole->first();

        $allSameRole = $byPosition->pluck('staff_id')->unique();
        if ($allSameRole->count() === 1) {
            return (int) $allSameRole->first();
        }

        return null;
    }

    private function normalizePosition(?string $position): string
    {
        $position = mb_strtolower(trim((string) $position));
        $position = preg_replace('/\s+kalurahan\s+bimomartani\s*$/iu', '', $position);
        return trim((string) preg_replace('/\s+/u', ' ', $position));
    }

    private function rewriteIds(string $table, string $column, array $map): void
    {
        if (! $map) return;
        $case = "CASE `{$column}`";
        foreach ($map as $from => $to) {
            $case .= ' WHEN ' . (int) $from . ' THEN ' . (int) $to;
        }
        $case .= " ELSE `{$column}` END";
        DB::table($table)->whereIn($column, array_map('intval', array_keys($map)))
            ->update([$column => DB::raw($case)]);
    }

    private function mappedRows(string $table, string $column, array $map): array
    {
        return DB::table($table)->get()->map(function ($row) use ($column, $map): array {
            $data = (array) $row;
            $value = $data[$column] ?? null;
            if ($value !== null) $data[$column] = $map[(int) $value] ?? null;
            return $data;
        })->all();
    }

    private function rebuildSqliteReferenceTables(array $typeRows, array $requestRows, array $regionRows, string $staffTable): void
    {
        $staffKey = $staffTable === 'staff' ? 'staff_id' : 'id';
        Schema::disableForeignKeyConstraints();

        try {
            Schema::drop('letter_requests');
            Schema::drop('letter_types');
            Schema::drop('regions');

            Schema::create('letter_types', function (Blueprint $table) use ($staffTable, $staffKey): void {
                $table->id('letter_type_id');
                $table->string('code', 20)->unique();
                $table->string('letter_name', 100);
                $table->enum('category', ['Perintah', 'Keterangan', 'Pengantar', 'Permohonan', 'Pernyataan']);
                $table->text('description')->nullable();
                $table->string('blade_view', 225)->nullable();
                $table->string('number_prefix', 50)->nullable();
                $table->string('classification_index', 20)->nullable();
                $table->string('processing_time', 50)->nullable();
                $table->enum('signature_method', ['digital', 'manual'])->nullable();
                $table->boolean('is_online')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->foreignId('signer_id')->nullable()->constrained($staffTable, $staffKey)->nullOnDelete();
                $table->index(['category', 'is_active']);
                $table->index(['is_online', 'is_active']);
                $table->index('classification_index');
            });

            Schema::create('letter_requests', function (Blueprint $table) use ($staffTable, $staffKey): void {
                $table->id('letter_request_id');
                $table->string('request_code', 30)->nullable()->unique();
                $table->foreignId('citizen_id')->nullable()->constrained('citizens', 'citizen_id');
                $table->string('applicant_name', 100)->nullable();
                $table->string('applicant_nik', 16)->nullable();
                $table->string('applicant_phone', 15)->nullable();
                $table->text('applicant_address')->nullable();
                $table->foreignId('letter_type_id')->constrained('letter_types', 'letter_type_id');
                $table->enum('status', ['submitted', 'verified', 'authorized', 'completed', 'rejected'])->default('submitted');
                $table->json('form_data')->nullable();
                $table->string('letter_number', 100)->nullable();
                $table->enum('signature_type', ['manual', 'digital'])->nullable();
                $table->boolean('with_stamp')->default(true);
                $table->foreignId('verified_by')->nullable()->constrained('users', 'user_id');
                $table->foreignId('authorized_by_signer_id')->nullable()->constrained($staffTable, $staffKey);
                $table->enum('source', ['Online', 'Manual (Kelurahan)'])->default('Manual (Kelurahan)');
                $table->text('notes')->nullable();
                $table->foreignId('authorized_by')->nullable()->constrained('users', 'user_id');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('authorized_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->string('result_file_path', 100)->nullable();
                $table->text('remarks')->nullable();
                $table->boolean('is_new_resident')->default(false);
                $table->index('status');
                $table->index('submitted_at');
                $table->index('applicant_nik');
            });

            Schema::create('regions', function (Blueprint $table) use ($staffTable, $staffKey): void {
                $table->id('region_id');
                $table->string('name');
                $table->string('head_name')->nullable();
                $table->foreignId('head_staff_id')->nullable()->constrained($staffTable, $staffKey)->nullOnDelete();
                $table->unsignedInteger('rw_count')->default(0);
                $table->unsignedInteger('rt_count')->default(0);
                $table->unsignedInteger('kk_count')->default(0);
                $table->unsignedInteger('population')->default(0);
                $table->unsignedInteger('male_count')->default(0);
                $table->unsignedInteger('female_count')->default(0);
                $table->timestamps();
            });

            if ($typeRows) DB::table('letter_types')->insert($typeRows);
            if ($requestRows) DB::table('letter_requests')->insert($requestRows);
            if ($regionRows) DB::table('regions')->insert($regionRows);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff')) return;

        Schema::create('staff', function (Blueprint $table): void {
            $table->id('staff_id');
            $table->string('name', 100);
            $table->string('position', 100);
            $table->string('level', 150)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->unsignedSmallInteger('end_year')->nullable();
            $table->string('photo', 255)->nullable();
            $table->string('signature_image', 255)->nullable();
            $table->boolean('is_signer')->default(false);
            $table->timestamps();
            $table->index(['is_signer', 'name']);
            $table->index('level');
        });

        $personToLegacy = [];
        foreach (DB::table('staffs')->orderBy('id')->get() as $person) {
            $assignments = DB::table('staff_assignments')->where('staff_id', $person->id)
                ->orderByDesc('is_signer')->orderByDesc('start_date')->orderByDesc('id')->get();
            if ($assignments->isEmpty()) $assignments = collect([(object) ['position' => 'Pejabat', 'description' => null, 'start_date' => null, 'end_date' => null, 'is_signer' => false]]);

            foreach ($assignments as $assignment) {
                $legacyId = DB::table('staff')->insertGetId([
                    'name' => $person->name,
                    'position' => $assignment->position,
                    'description' => $assignment->description,
                    'start_year' => $assignment->start_date ? (int) substr($assignment->start_date, 0, 4) : null,
                    'end_year' => $assignment->end_date ? (int) substr($assignment->end_date, 0, 4) : null,
                    'photo' => $person->photo,
                    'signature_image' => $person->signature_image,
                    'is_signer' => (bool) $assignment->is_signer,
                    'created_at' => $person->created_at ?? now(),
                    'updated_at' => now(),
                ], 'staff_id');
                if (! isset($personToLegacy[$person->id]) || $assignment->is_signer) {
                    $personToLegacy[$person->id] = $legacyId;
                }
            }
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            $typeRows = $this->mappedRows('letter_types', 'signer_id', $personToLegacy);
            $requestRows = $this->mappedRows('letter_requests', 'authorized_by_signer_id', $personToLegacy);
            $regionRows = $this->mappedRows('regions', 'head_staff_id', $personToLegacy);
            $this->rebuildSqliteReferenceTables($typeRows, $requestRows, $regionRows, 'staff');
            return;
        }

        Schema::table('letter_types', fn (Blueprint $table) => $table->dropForeign('letter_types_signer_id_foreign'));
        Schema::table('letter_requests', fn (Blueprint $table) => $table->dropForeign('letter_requests_authorized_by_signer_id_foreign'));
        Schema::table('regions', fn (Blueprint $table) => $table->dropForeign('regions_head_staff_id_foreign'));

        $this->rewriteIds('letter_types', 'signer_id', $personToLegacy);
        $this->rewriteIds('letter_requests', 'authorized_by_signer_id', $personToLegacy);
        $this->rewriteIds('regions', 'head_staff_id', $personToLegacy);

        Schema::table('letter_types', function (Blueprint $table): void {
            $table->foreign('signer_id')->references('staff_id')->on('staff')->nullOnDelete();
        });
        Schema::table('letter_requests', function (Blueprint $table): void {
            $table->foreign('authorized_by_signer_id')->references('staff_id')->on('staff');
        });
        Schema::table('regions', function (Blueprint $table): void {
            $table->foreign('head_staff_id')->references('staff_id')->on('staff')->nullOnDelete();
        });
    }
};
