<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class status_permintaan_komplain extends Model
{
    protected $table = 'status_permintaan_komplain';

    protected $fillable = [
        'id',
        'status'
    ];
}
