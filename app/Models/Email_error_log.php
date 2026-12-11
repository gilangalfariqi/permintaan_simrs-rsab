<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Email_error_log extends Model
{
    //
    protected $fillable = [
        'id',
        'email_tujuan',
        'history_id',
        'error'
    ];
}
