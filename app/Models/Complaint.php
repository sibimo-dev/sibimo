<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'reporter_name',
    'reporter_phone',
    'category',
    'title',
    'description',
    'location',
    'latitude',
    'longitude',
    'status',
    'is_published',
    'submitted_at',
    'resolved_at',
    'resolution_description',
])]
class Complaint extends Model
{
    use HasFactory;

    /**
     * Table name.
     */
    protected $table = 'complaints';

    /**
     * Primary key.
     */
    protected $primaryKey = 'complaint_id';

    /**
     * Primary key type.
     */
    protected $keyType = 'int';

    /**
     * Auto increment.
     */
    public $incrementing = true;

    public $timestamps = false;

    /**
     * Cast attributes.
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'submitted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function attachments()
    {
        return $this->hasMany(ComplaintAttachment::class, 'complaint_id', 'complaint_id')
            ->where('type', 'report');
    }

    public function resolutionAttachments()
    {
        return $this->hasMany(ComplaintAttachment::class, 'complaint_id', 'complaint_id')
            ->where('type', 'resolution');
    }

    public function statusHistories()
    {
        return $this->hasMany(ComplaintStatusHistory::class, 'complaint_id', 'complaint_id');
    }
}
