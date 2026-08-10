<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintSetting extends Model
{
    protected $fillable = [
        'cost_per_page',
    ];

    protected $casts = [
        'cost_per_page' => 'decimal:4',
    ];
}
