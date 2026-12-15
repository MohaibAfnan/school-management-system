<?php

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    /**
     * Define a student record with no school or portal account attached.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstNames = [
            'Ayan', 'Ayesha', 'Hamza', 'Zara', 'Hassan', 'Eman', 'Bilal', 'Fatima',
            'Zain', 'Hira', 'Saad', 'Maryam', 'Daniyal', 'Noor', 'Yousuf', 'Sara',
        ];
        $lastNames = ['Khan', 'Baloch', 'Ahmed', 'Shah', 'Mengal', 'Bugti', 'Kakar', 'Raza'];

        return [
            'first_name' => fake()->randomElement($firstNames),
            'middle_name' => null,
            'last_name' => fake()->randomElement($lastNames),
            'date_of_birth' => fake()->dateTimeBetween('-18 years', '-4 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(['female', 'male', 'other']),
            'admission_date' => fake()->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'admission_type' => fake()->randomElement(['new', 'transfer', 'returning']),
            'nationality' => 'Pakistani',
            'status' => 'active',
        ];
    }
}
