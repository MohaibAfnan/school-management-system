<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
        });

        // Keep existing family addresses when converting the guardian record into the shared source.
        DB::table('guardians')->select(['id', 'school_id', 'address', 'city', 'district'])
            ->orderBy('id')->chunkById(200, function ($guardians): void {
                foreach ($guardians as $guardian) {
                    $primaryStudent = DB::table('student_guardians')
                        ->join('students', function ($join): void {
                            $join->on('students.id', '=', 'student_guardians.student_id')
                                ->on('students.school_id', '=', 'student_guardians.school_id');
                        })
                        ->where('student_guardians.school_id', $guardian->school_id)
                        ->where('student_guardians.guardian_id', $guardian->id)
                        ->where('student_guardians.is_primary', true)
                        ->first(['students.address', 'students.city', 'students.district']);

                    if (! $primaryStudent) continue;

                    $location = [];
                    foreach (['address', 'city', 'district'] as $field) {
                        if (blank($guardian->{$field}) && filled($primaryStudent->{$field})) {
                            $location[$field] = $primaryStudent->{$field};
                        }
                    }

                    if ($location) {
                        DB::table('guardians')->where('school_id', $guardian->school_id)
                            ->where('id', $guardian->id)->update($location);
                    }
                }
            }, 'id');
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->dropColumn(['address', 'city', 'district']);
        });
    }
};
