<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assign_Komplain extends Model
{
    protected $table = 'assign_komplains';

    protected $fillable = [
        'permintaan_id',
        'user_id',
        'status',
        'proses_at',
        'selesai_at',
        'ulasan',
        'rating',
        'ulasan_at',
        'is_end',
    ];

    protected $casts = [
        'proses_at' => 'datetime',
        'selesai_at' => 'datetime',
        'rating' => 'integer',
        'ulasan_at' => 'datetime',
        'is_end' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function permintaan(): BelongsTo
    {
        return $this->belongsTo(Permintaan_komplain::class, 'permintaan_id', 'id');
    }
}
