<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $primaryKey = 'announcement_id';

    protected $fillable = [
        'content',
        'is_permanent',
        'start_date',
        'end_date',
    ];

    protected $casts = [
        'is_permanent' => 'boolean',
        'start_date'   => 'date:Y-m-d',
        'end_date'     => 'date:Y-m-d',
    ];

    /** Pengumuman yang sedang berlaku: permanen, atau hari ini ada di antara tanggal mulai & selesai. */
    public function scopeActive(Builder $query): Builder
    {
        $today = Carbon::today('Asia/Jakarta')->toDateString();

        return $query->where(function (Builder $q) use ($today) {
            $q->where('is_permanent', true)
              ->orWhere(function (Builder $d) use ($today) {
                  $d->whereDate('start_date', '<=', $today)
                    ->whereDate('end_date', '>=', $today);
              });
        });
    }
}