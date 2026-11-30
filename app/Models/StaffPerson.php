<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;

class StaffPerson extends Model
{
    use SoftDeletes;

    protected $table = 'staffs';
    protected $guarded = [];
    protected $appends = ['staff_id', 'position'];

    protected function casts(): array
    {
        return ['birth_date' => 'date:Y-m-d'];
    }

    protected $appends = ['staff_id', 'position'];

    // Compatibility API: surat masih memakai nama field staff_id, tetapi nilainya
    // sekarang selalu berasal dari primary key staffs.id.
    public function getStaffIdAttribute(): int
    {
        return (int) $this->getKey();
    }

    // Posisi signer berasal dari penugasan aktif, bukan kolom duplikat di tabel orang.
    public function getPositionAttribute(): ?string
    {
        $assignments = $this->relationLoaded('assignments')
            ? $this->getRelation('assignments')
            : $this->assignments()->orderByDesc('start_date')->orderByDesc('id')->get();
        $assignments = $assignments->sort(fn (StaffAssignment $left, StaffAssignment $right) =>
            (($right->start_date?->timestamp ?? 0) <=> ($left->start_date?->timestamp ?? 0))
            ?: ($right->id <=> $left->id)
        );
        $today = today()->toDateString();
        $active = $assignments->filter(fn (StaffAssignment $assignment) =>
            !$assignment->end_date || $assignment->end_date->format('Y-m-d') >= $today
        );

        return $active->first(fn (StaffAssignment $assignment) => $assignment->is_signer)?->position
            ?? $active->first()?->position
            ?? $assignments->first()?->position;
    }

    public function assignments()
    {
        return $this->hasMany(StaffAssignment::class, 'staff_id');
    }

    public function currentSignerAssignment()
    {
        return $this->hasOne(StaffAssignment::class, 'staff_id')
            ->where('is_signer', true)
            ->latestOfMany('id');
    }

    protected function staffId(): Attribute
    {
        return Attribute::get(fn () => (int) $this->getKey());
    }

    protected function position(): Attribute
    {
        return Attribute::get(fn () => $this->currentSignerAssignment?->position);
    }

    public function bioPayload(): array
    {
        return [
            'gender' => $this->gender,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'education' => $this->education,
            'major' => $this->major,
            'school_name' => $this->school_name,
            'graduation_year' => $this->graduation_year,
        ];
    }

    // Semua penugasan orang ini (termasuk yang sudah berakhir), terbaru di atas.
    public function historyPayload(): array
    {
        return $this->assignments
            ->sortByDesc(fn ($a) => $a->start_date?->timestamp ?? 0)
            ->values()
            ->map(fn (StaffAssignment $a) => [
                'id' => $a->id,
                'position' => $a->position,
                'region_name' => $a->padukuhan?->name
                    ?? $a->rw?->region?->name
                    ?? $a->rt?->rw?->region?->name
                    ?? $a->rt?->number
                    ?? $a->rw?->number,
                'start_date' => $a->start_date?->format('Y-m-d'),
                'end_date' => $a->end_date?->format('Y-m-d'),
                'term_end_date' => $a->term_end_date?->format('Y-m-d'),
                'sk_number' => $a->sk_number,
                'sk_date' => $a->sk_date?->format('Y-m-d'),
                'sk_issuer' => $a->sk_issuer,
                'sk_document' => $a->sk_document,
                'sk_document_name' => $a->sk_document_name,
                'is_signer' => (bool) $a->is_signer,
            ])->all();
    }
}
