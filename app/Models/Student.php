<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id', 'user_id', 'admission_number', 'first_name', 'middle_name', 'last_name', 'date_of_birth', 'gender',
        'student_email', 'admission_date', 'admission_type', 'school_class_id', 'school_class_section_id', 'academic_year_id',
        'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'secondary_contact', 'guardian_occupation',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship', 'address', 'city', 'district',
        'nationality', 'identification_number', 'previous_school', 'blood_group', 'allergies', 'medical_notes', 'photo_path', 'status',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'admission_date' => 'date'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class); }
    public function section(): BelongsTo { return $this->belongsTo(SchoolClassSection::class, 'school_class_section_id'); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function movements(): HasMany { return $this->hasMany(StudentMovement::class)->latest('effective_date'); }
}
