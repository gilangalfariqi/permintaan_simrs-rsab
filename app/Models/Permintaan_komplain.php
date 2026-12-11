<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Permintaan_komplain extends Model
{
    protected $fillable = [
        'id',
        'unit_kerja',
        'permintaan',
        'pic',
        'kerusakan',
        'keterangan',
        'keterangan_proses',
        'keterangan_selesai',
        'keterangan_pending',
        'keterangan_batal',
        'file_dukung',
        'status_id',
        'tanggal_estimasi',
        'ticket_no',
        'pending_at',
        'selesai_at',
        'batal_at',
        'extension',
        'no_telepon',
        'proses_at',
        'ulasan',
        'rating',
        'ulasan_at',
    ];

    protected $casts = [
        'tanggal_estimasi' => 'date',
        'ulasan_at' => 'datetime',
    ];

    public function teknisi()
    {
        return $this->belongsToMany(
            User::class,
            'assign_komplains',
            'permintaan_id',
            'user_id'
        )->withPivot(['id', 'proses_at', 'selesai_at', 'rating', 'ulasan', 'ulasan_at', 'is_end', 'created_at', 'status']);
    }

    public function assignRecords()
    {
        return $this->hasMany(Assign_Komplain::class, 'permintaan_id')
            ->orderBy('id', 'asc');
    }

    public function status()
    {
        return $this->belongsTo(status_permintaan_komplain::class, 'status_id');
    }

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) =>
            $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    protected function updatedAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) =>
            $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    protected function batalAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) =>
            $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    protected function pendingAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) =>
            $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    protected function selesaiAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) =>
            $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    public function getTanggalEstimasiAttribute($value)
    {
        return $value
            ? Carbon::parse($value)->format('d-m-Y')
            : null;
    }

    protected function noTelepon(): Attribute
    {
        return Attribute::make(
            get: fn($value) =>
            $value
                ? str_repeat('*', max(strlen($value) - 4, 0)) . substr($value, -4)
                : null
        );
    }
}
