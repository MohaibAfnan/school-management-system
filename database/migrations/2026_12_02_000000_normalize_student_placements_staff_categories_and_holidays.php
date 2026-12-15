<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const HOLIDAY_DEFAULTS = [
        'public' => 'Public holiday',
        'religious' => 'Religious holiday',
        'school' => 'School holiday',
        'winter' => 'Winter break',
        'summer' => 'Summer break',
        'other' => 'Other',
    ];

    public function up(): void
    {
        $this->normalizeStaffCategories();
        $this->normalizeHolidayCategories();
        $this->removeStudentPlacementCopies();
    }

    private function normalizeStaffCategories(): void
    {
        Schema::create('school_staff_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('slug', 80);
            $table->boolean('is_teaching')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'slug'], 'staff_categories_school_slug_unique');
            $table->unique(['school_id', 'id'], 'staff_categories_school_record_unique');
        });

        $now = now();
        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            foreach ([['Teacher', 'teacher', true], ['Office staff', 'office', false], ['Support staff', 'support', false]] as [$name, $slug, $teaching]) {
                DB::table('school_staff_categories')->insertOrIgnore([
                    'school_id' => $schoolId, 'name' => $name, 'slug' => $slug, 'is_teaching' => $teaching,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('staff_category_id')->nullable()->after('user_id');
            $table->string('contact_email')->nullable()->after('last_name');
        });

        // A profile email is an account email when linked to a user; otherwise it is a staff contact address.
        // Keep distinct contact addresses while removing exact copies of users.email.
        DB::statement('UPDATE school_staff_profiles SET contact_email = email WHERE email IS NOT NULL AND (user_id IS NULL OR NOT EXISTS (SELECT 1 FROM users WHERE users.id = school_staff_profiles.user_id AND lower(users.email) = lower(school_staff_profiles.email)))');

        $categories = DB::table('school_staff_profiles')->select('school_id', 'staff_type')->distinct()->get();
        foreach ($categories as $legacy) {
            $name = trim((string) $legacy->staff_type);
            $slug = Str::slug(mb_strtolower($name));
            if ($slug === '') {
                $slug = 'category-'.substr(hash('sha256', $name), 0, 12);
            }

            $categoryId = DB::table('school_staff_categories')
                ->where('school_id', $legacy->school_id)->where('slug', $slug)->value('id');

            if (! $categoryId) {
                $categoryId = DB::table('school_staff_categories')->insertGetId([
                    'school_id' => $legacy->school_id,
                    'name' => $name,
                    'slug' => $slug,
                    'is_teaching' => $slug === 'teacher' || str_contains($slug, 'teacher'),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('school_staff_profiles')->where('school_id', $legacy->school_id)
                ->whereRaw('lower(trim(staff_type)) = ?', [mb_strtolower($name)])
                ->update(['staff_category_id' => $categoryId]);
        }

        if (DB::table('school_staff_profiles')->whereNull('staff_category_id')->exists()) {
            throw new RuntimeException('Cannot normalize staff categories: at least one profile has no category.');
        }

        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('staff_category_id')->nullable(false)->change();
            $table->unique('user_id', 'staff_profile_user_unique');
            $table->unique(['school_id', 'id'], 'staff_profiles_school_record_unique');
            $table->foreign(['school_id', 'staff_category_id'], 'staff_profiles_category_tenant_fk')
                ->references(['school_id', 'id'])->on('school_staff_categories')->restrictOnDelete();
        });

        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $table->dropIndex('school_staff_profiles_school_id_staff_type_status_index');
            $table->dropColumn(['staff_type', 'email']);
            $table->index(['school_id', 'staff_category_id', 'status'], 'staff_profiles_category_status_index');
        });
    }

    private function normalizeHolidayCategories(): void
    {
        Schema::table('school_holiday_categories', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable()->after('name');
        });

        foreach (DB::table('school_holiday_categories')->orderBy('id')->get() as $category) {
            $slug = Str::slug(mb_strtolower(trim((string) $category->name)));
            if ($slug === '') {
                $slug = 'category-'.substr(hash('sha256', (string) $category->name), 0, 12);
            }

            DB::table('school_holiday_categories')->where('id', $category->id)->update(['slug' => $slug]);
        }

        $schools = DB::table('schools')->pluck('id');
        $now = now();
        foreach ($schools as $schoolId) {
            foreach (self::HOLIDAY_DEFAULTS as $slug => $name) {
                $this->ensureHolidayCategory((int) $schoolId, $name, $now, $slug);
            }
        }

        foreach (DB::table('school_holidays')->select('school_id', 'category')->distinct()->get() as $legacy) {
            $this->ensureHolidayCategory((int) $legacy->school_id, trim((string) $legacy->category), $now);
        }

        // Collapse categories which differ only by casing/spacing before adding a normalized key.
        $seen = [];
        foreach (DB::table('school_holiday_categories')->orderBy('id')->get() as $category) {
            $key = $category->school_id.':'.Str::slug(mb_strtolower(trim((string) $category->name)));
            if (! isset($seen[$key])) {
                $seen[$key] = $category->id;
                continue;
            }

            DB::table('school_holiday_categories')->where('id', $category->id)->delete();
        }

        Schema::table('school_holiday_categories', function (Blueprint $table): void {
            $table->unique(['school_id', 'slug'], 'holiday_categories_school_slug_unique');
            $table->unique(['school_id', 'id'], 'holiday_categories_school_record_unique');
        });

        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->unsignedBigInteger('holiday_category_id')->nullable()->after('school_id');
        });

        foreach (DB::table('school_holidays')->select('id', 'school_id', 'category')->get() as $holiday) {
            $slug = Str::slug(mb_strtolower(trim((string) $holiday->category)));
            $categoryId = DB::table('school_holiday_categories')->where('school_id', $holiday->school_id)
                ->where('slug', $slug)->value('id');

            if (! $categoryId) {
                $categoryId = $this->ensureHolidayCategory((int) $holiday->school_id, trim((string) $holiday->category), $now);
            }

            DB::table('school_holidays')->where('id', $holiday->id)->update(['holiday_category_id' => $categoryId]);
        }

        if (DB::table('school_holidays')->whereNull('holiday_category_id')->exists()) {
            throw new RuntimeException('Cannot normalize holidays: at least one holiday has no category.');
        }

        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->unsignedBigInteger('holiday_category_id')->nullable(false)->change();
            $table->foreign(['school_id', 'holiday_category_id'], 'holidays_category_tenant_fk')
                ->references(['school_id', 'id'])->on('school_holiday_categories')->restrictOnDelete();
        });

        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->dropColumn('category');
        });

        Schema::table('school_holiday_categories', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable(false)->change();
        });
    }

    private function ensureHolidayCategory(int $schoolId, string $name, mixed $now, ?string $slugOverride = null): int
    {
        $name = trim($name);
        $slug = $slugOverride ?? Str::slug(mb_strtolower($name));
        if ($slug === '') {
            $slug = 'category-'.substr(hash('sha256', $name), 0, 12);
        }

        $existingId = DB::table('school_holiday_categories')
            ->where('school_id', $schoolId)->where('slug', $slug)->value('id');
        if ($existingId) {
            return (int) $existingId;
        }

        return (int) DB::table('school_holiday_categories')->insertGetId([
            'school_id' => $schoolId,
            'name' => $name,
            'slug' => $slug,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function removeStudentPlacementCopies(): void
    {
        $unmatched = DB::table('students as s')->where(function ($query): void {
            $query->whereNotNull('admission_number')->orWhereNotNull('school_class_id')
                ->orWhereNotNull('school_class_section_id')->orWhereNotNull('academic_year_id');
        })->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('student_enrollments as e')
                ->whereColumn('e.school_id', 's.school_id')->whereColumn('e.student_id', 's.id')
                ->whereColumn('e.academic_year_id', 's.academic_year_id')
                ->whereColumn('e.roll_number', 's.admission_number')
                ->whereColumn('e.school_class_section_id', 's.school_class_section_id');
        })->exists();

        if ($unmatched) {
            throw new RuntimeException('Cannot remove duplicated student placement fields: a student does not have a matching enrollment row.');
        }

        if (DB::table('students')->whereNotNull('student_email')->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('users as u')->whereColumn('u.id', 'students.user_id')
                ->whereRaw('lower(u.email) = lower(students.student_email)');
        })->exists()) {
            throw new RuntimeException('Cannot remove student email copies: at least one profile email differs from its login account.');
        }

        if (DB::table('students')->whereNotNull('user_id')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Cannot enforce one student profile per login: duplicate user links exist.');
        }

        if (DB::table('school_staff_profiles')->whereNotNull('user_id')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Cannot enforce one staff profile per login: duplicate user links exist.');
        }

        Schema::table('students', function (Blueprint $table): void {
            $table->unique('user_id', 'student_profile_user_unique');
            $table->index(['school_id', 'middle_name'], 'students_school_middle_name_index');
        });

        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->index(['school_id', 'academic_year_id', 'roll_number'], 'student_enrollments_school_year_roll_index');
        });

        Schema::table('guardians', function (Blueprint $table): void {
            $table->index(['school_id', 'email'], 'guardians_school_email_index');
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex('students_placement_search_index');
            $table->dropIndex('students_school_id_school_class_id_status_index');
            $table->dropUnique('students_school_roll_unique');
            $this->dropForeign($table, 'students_school_class_id_foreign', ['school_class_id']);
            $this->dropForeign($table, 'students_school_class_section_id_foreign', ['school_class_section_id']);
            $this->dropForeign($table, 'students_academic_year_id_foreign', ['academic_year_id']);
        });

        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->dropColumn(['admission_date', 'admission_type', 'previous_school']);
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn(['student_email', 'admission_number', 'school_class_id', 'school_class_section_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('student_email')->nullable();
            $table->string('admission_number')->nullable();
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('school_class_section_id')->nullable()->constrained('school_class_sections')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::statement('UPDATE students SET student_email = (SELECT email FROM users WHERE users.id = students.user_id AND users.email NOT LIKE "%@students.eduminio.local")');
        DB::statement('UPDATE students SET admission_number = (SELECT roll_number FROM student_enrollments WHERE student_enrollments.student_id = students.id ORDER BY academic_year_id DESC LIMIT 1)');
        DB::statement('UPDATE students SET academic_year_id = (SELECT academic_year_id FROM student_enrollments WHERE student_enrollments.student_id = students.id ORDER BY academic_year_id DESC LIMIT 1)');
        DB::statement('UPDATE students SET school_class_section_id = (SELECT school_class_section_id FROM student_enrollments WHERE student_enrollments.student_id = students.id ORDER BY academic_year_id DESC LIMIT 1)');
        DB::statement('UPDATE students SET school_class_id = (SELECT school_class_sections.school_class_id FROM school_class_sections WHERE school_class_sections.id = students.school_class_section_id)');

        Schema::table('students', function (Blueprint $table): void {
            $table->unique(['school_id', 'admission_number'], 'students_school_roll_unique');
            $table->index(['school_id', 'school_class_id', 'status']);
            $table->index(['school_id', 'academic_year_id', 'school_class_section_id', 'status'], 'students_placement_search_index');
        });

        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->date('admission_date')->nullable();
            $table->string('admission_type', 30)->nullable();
            $table->string('previous_school', 180)->nullable();
        });
        DB::statement('UPDATE student_enrollments SET admission_date = (SELECT admission_date FROM students WHERE students.id = student_enrollments.student_id), admission_type = (SELECT admission_type FROM students WHERE students.id = student_enrollments.student_id), previous_school = (SELECT previous_school FROM students WHERE students.id = student_enrollments.student_id)');

        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique('student_profile_user_unique');
            $table->dropIndex('students_school_middle_name_index');
        });

        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->dropIndex('student_enrollments_school_year_roll_index');
        });

        Schema::table('guardians', function (Blueprint $table): void {
            $table->dropIndex('guardians_school_email_index');
        });

        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->string('category', 60)->nullable();
        });
        DB::statement('UPDATE school_holidays SET category = (SELECT name FROM school_holiday_categories WHERE school_holiday_categories.id = school_holidays.holiday_category_id)');
        Schema::table('school_holidays', function (Blueprint $table): void {
            $this->dropForeign($table, 'holidays_category_tenant_fk', ['school_id', 'holiday_category_id']);
            $table->dropColumn('holiday_category_id');
        });
        Schema::table('school_holiday_categories', function (Blueprint $table): void {
            $table->dropUnique('holiday_categories_school_slug_unique');
            $table->dropUnique('holiday_categories_school_record_unique');
            $table->dropColumn('slug');
        });

        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $table->string('staff_type', 80)->nullable();
            $table->string('email')->nullable();
        });
        DB::statement('UPDATE school_staff_profiles SET staff_type = (SELECT name FROM school_staff_categories WHERE school_staff_categories.id = school_staff_profiles.staff_category_id)');
        DB::statement('UPDATE school_staff_profiles SET email = COALESCE(contact_email, (SELECT email FROM users WHERE users.id = school_staff_profiles.user_id))');
        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $this->dropForeign($table, 'staff_profiles_category_tenant_fk', ['school_id', 'staff_category_id']);
            $table->dropIndex('staff_profiles_category_status_index');
            $table->dropUnique('staff_profiles_school_record_unique');
            $table->dropUnique('staff_profile_user_unique');
            $table->dropColumn(['staff_category_id', 'contact_email']);
        });
        Schema::dropIfExists('school_staff_categories');
    }

    private function dropForeign(Blueprint $table, string $name, array $columns): void
    {
        $table->dropForeign(DB::connection()->getDriverName() === 'sqlite' ? $columns : $name);
    }
};
