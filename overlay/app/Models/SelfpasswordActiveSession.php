<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SelfpasswordActiveSession extends Model
{
    protected $fillable = [
        'session_id',
        'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];
}
