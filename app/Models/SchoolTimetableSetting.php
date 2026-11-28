<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolTimetableSetting extends Model
{
    protected $fillable = ['school_id', 'academic_year_id', 'working_days'];

    protected function casts(): array
    {
        return ['working_days' => 'array'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
}
