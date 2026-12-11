<?php

namespace App\Models;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class History_permintaan_komplain extends Model
{
    protected $table = 'history_permintaan_komplain';

    protected $fillable = [
        'id',
        'permintaan_id',
        'status_id',
        'keterangan',
        'user_input'
    ];
    //
    public function status()
    {
        return $this->belongsTo(Status_permintaan_komplain::class, 'status_id');
    }

    public function permintaan()
    {
        return $this->belongsTo(Permintaan_komplain::class, 'permintaan_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_input');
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
};