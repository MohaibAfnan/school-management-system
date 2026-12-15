<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolEmailDelivery extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'attempts' => 'integer', 'attempted_at' => 'datetime',
            'sent_at' => 'datetime', 'next_attempt_at' => 'datetime'];
    }
}
