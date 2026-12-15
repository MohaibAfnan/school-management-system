<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolRenewalRequest extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['receipt_path'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'amount_pkr' => 'integer', 'duration_months' => 'integer'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
