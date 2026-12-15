<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id', 'user_id', 'first_name', 'middle_name', 'last_name', 'date_of_birth', 'gender',
        'admission_date', 'admission_type',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
        'nationality', 'identification_number', 'previous_school', 'blood_group', 'allergies', 'medical_notes', 'photo_path', 'status',
    ];

    protected $appends = [
        'admission_number', 'school_class_id', 'school_class_section_id', 'academic_year_id',
        'school_class', 'section', 'academic_year',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'admission_date' => 'date'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function movements(): HasMany { return $this->hasMany(StudentMovement::class)->latest('effective_date'); }
    public function enrollments(): HasMany { return $this->hasMany(StudentEnrollment::class)->orderByDesc('academic_year_id'); }
    public function currentEnrollment(): HasOne { return $this->hasOne(StudentEnrollment::class)->latestOfMany('created_at'); }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')
            ->withPivot(['school_id', 'relationship', 'is_primary', 'is_emergency_contact', 'can_pick_up', 'receives_notifications'])
            ->withTimestamps();
    }

    public function primaryGuardian(): BelongsToMany
    {
        return $this->guardians()->wherePivot('is_primary', true);
    }

    protected function admissionNumber(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->roll_number);
    }

    protected function schoolClassId(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->section?->school_class_id);
    }

    protected function schoolClassSectionId(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->school_class_section_id);
    }

    protected function academicYearId(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->academic_year_id);
    }

    protected function schoolClass(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->section?->schoolClass);
    }

    protected function section(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->section);
    }

    protected function academicYear(): Attribute
    {
        return Attribute::get(fn () => $this->currentEnrollment?->academicYear);
    }

    protected function studentEmail(): Attribute
    {
        return Attribute::get(function (): ?string {
            $email = $this->user?->email;

            return $email && ! str_ends_with(strtolower($email), '@students.eduminio.local') ? $email : null;
        });
    }
}
