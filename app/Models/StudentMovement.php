<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMovement extends Model
{
    protected $fillable = [
        'school_id', 'student_id', 'movement_type', 'effective_date',
        'from_roll_number', 'to_roll_number',
        'from_academic_year_id', 'to_academic_year_id',
        'from_school_class_id', 'from_school_class_section_id',
        'to_school_class_id', 'to_school_class_section_id',
        'from_academic_year_name', 'to_academic_year_name',
        'from_class_name', 'from_section_name', 'to_class_name', 'to_section_name',
        'destination_school', 'reason', 'performed_by',
    ];

    protected function casts(): array
    {
        return ['effective_date' => 'date'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function fromAcademicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class, 'from_academic_year_id'); }
    public function toAcademicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class, 'to_academic_year_id'); }
    public function fromClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'from_school_class_id'); }
    public function fromSection(): BelongsTo { return $this->belongsTo(SchoolClassSection::class, 'from_school_class_section_id'); }
    public function toClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'to_school_class_id'); }
    public function toSection(): BelongsTo { return $this->belongsTo(SchoolClassSection::class, 'to_school_class_section_id'); }
    public function performedBy(): BelongsTo { return $this->belongsTo(User::class, 'performed_by'); }
}
