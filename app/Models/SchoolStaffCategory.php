<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolStaffCategory extends Model
{
    protected $fillable = ['school_id', 'name', 'slug', 'is_teaching'];

    protected function casts(): array
    {
        return ['is_teaching' => 'boolean'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function staffProfiles(): HasMany
    {
        return $this->hasMany(SchoolStaffProfile::class, 'staff_category_id');
    }
}
