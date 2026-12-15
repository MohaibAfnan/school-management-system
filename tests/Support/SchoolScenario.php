<?php

namespace Tests\Support;

use App\Models\AcademicYear;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\User;
use Illuminate\Support\Str;

class SchoolScenario
{
    public static function create(bool $active = true): array
    {
        $school = School::create(['name' => 'Test School', 'slug' => 'test-'.Str::lower(Str::random(8)),
            'email' => 'school@example.test', 'phone' => '03000000000', 'address' => 'Test Street',
            'city' => 'Quetta', 'province' => 'Balochistan', 'country' => 'Pakistan', 'status' => 'active']);
        $admin = User::factory()->create(['school_id' => $school->id]);
        $admin->schoolMemberships()->create(['school_id' => $school->id, 'role' => 'school_admin', 'is_active' => true]);
        $plan = Plan::create(['name' => 'Annual', 'code' => Str::random(10), 'price_pkr' => 12000, 'duration_months' => 12, 'is_active' => true]);
        $school->subscriptions()->create(['plan_id' => $plan->id, 'price_pkr' => 12000, 'status' => 'active',
            'starts_at' => now()->subYear(), 'ends_at' => $active ? now()->addMonth() : now()->subDay()]);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => 'Current', 'start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear(), 'is_current' => true]);
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Grade 8', 'code' => 'G8', 'sort_order' => 8, 'is_active' => true]);
        $section = SchoolClassSection::create(['school_class_id' => $class->id, 'name' => 'A', 'is_active' => true]);

        return compact('school', 'admin', 'plan', 'year', 'class', 'section');
    }

    public static function admission(array $scenario, string $firstName = 'Ali'): array
    {
        return ['first_name' => $firstName, 'last_name' => 'Khan', 'gender' => 'male', 'admission_date' => now()->toDateString(),
            'admission_type' => 'new', 'school_class_id' => $scenario['class']->id, 'school_class_section_id' => $scenario['section']->id,
            'academic_year_id' => $scenario['year']->id, 'guardian_name' => 'Test Guardian', 'guardian_phone' => '03001234567',
            'guardian_relationship' => 'Father', 'guardian_cnic' => '5410100000001', 'address' => 'Family Street', 'city' => 'Quetta',
            'emergency_contact_same_as_guardian' => true, 'email_credentials' => false];
    }
}
