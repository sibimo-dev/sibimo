<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'request_code',
    'citizen_id',
    'applicant_name',
    'applicant_nik',
    'applicant_phone',
    'applicant_address',
    'letter_type_id',
    'status',
    'signature_type',
    'with_stamp',
    'letter_number',
    'verified_by',
    'authorized_by_signer_id',
    'source',
    'notes',
    'form_data',
    'submitted_at',
    'verified_at',
    'authorized_at',
    'completed_at',
    'is_new_resident',
])]
class LetterRequest extends Model
{
    use HasFactory;

    protected $table = 'letter_requests';
    protected $primaryKey = 'letter_request_id';
    protected $keyType = 'int';
    public $incrementing = true;
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'form_data' => 'array',
            'is_new_resident' => 'boolean',
            'with_stamp' => 'boolean',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'authorized_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function citizen()
    {
        return $this->belongsTo(Citizen::class, 'citizen_id', 'citizen_id');
    }

    public function letterType()
    {
        return $this->belongsTo(LetterType::class, 'letter_type_id', 'letter_type_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by', 'user_id');
    }

    public function authorizedSigner()
    {
        return $this->belongsTo(StaffPerson::class, 'authorized_by_signer_id', 'id')
            ->with('assignments');
    }

    public function attachments()
    {
        return $this->hasMany(LetterRequestAttachment::class, 'letter_request_id', 'letter_request_id');
    }

    public function statusHistories()
    {
        return $this->hasMany(LetterRequestStatusHistory::class, 'letter_request_id', 'letter_request_id');
    }

    protected static function booted(): void
    {
        static::creating(function (LetterRequest $letterRequest) {
            if (empty($letterRequest->request_code)) {
                $prefix = 'REQ-' . now()->format('Ymd');
                $codes = static::where('request_code', 'like', "{$prefix}-%")->pluck('request_code');
                $maxNum = 0;
                foreach ($codes as $c) {
                    $num = (int) substr((string) $c, strlen($prefix) + 1);
                    if ($num > $maxNum) {
                        $maxNum = $num;
                    }
                }
                $letterRequest->request_code = $prefix . '-' . str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
            }
            if (empty($letterRequest->submitted_at)) {
                $letterRequest->submitted_at = now();
            }
            if (empty($letterRequest->status)) {
                $letterRequest->status = 'submitted';
            }
        });
    }
}
