<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Permintaan extends Model
{
    protected $fillable = [
        'unit_kerja',
        'permintaan',
        'pic',
        'email',
        'no_telpon',
        'keterangan',
        'file_dukung',
        'status_id',
        'tanggal_estimasi',
        'ticket_no',
    ];

    protected $casts = [
        'tanggal_estimasi' => 'date',
    ];

    public function status()
    {
        return $this->belongsTo(Status_permintaan::class, 'status_id');
    }

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) =>
                $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    protected function updatedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) =>
                $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null
        );
    }

    public function getTanggalEstimasiAttribute($value)
    {
        return $value
            ? Carbon::parse($value)->format('d-m-Y')
            : null;
    }
}
