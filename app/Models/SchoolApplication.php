<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolApplication extends Model
{
    protected $fillable = [
        'reference', 'school_name', 'school_email', 'school_phone', 'school_address', 'city', 'province', 'country',
        'administrator_name', 'administrator_email', 'administrator_phone', 'plan_id', 'payment_method', 'status',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SchoolPayment::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
