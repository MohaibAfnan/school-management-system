<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\SchoolTimetableEntry;
use App\Models\SchoolTimetablePeriod;
use App\Models\StudentMovement;
use App\Services\AttendanceService;
use App\Services\ResultService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SchoolDemoActivitySeeder extends Seeder
{
    public function run(int $schoolId): void
    {
        $school = School::findOrFail($schoolId);
        $admin = $school->users()->whereHas('schoolMemberships', fn ($q) => $q->where('role', 'school_admin')->where('is_active', true))->firstOrFail();
        $year = $school->academicYears()->where('is_current', true)->firstOrFail();
        $today = now('Asia/Karachi')->toDateString();
        $yearStart = $year->start_date->toDateString();
        $sampleDate = $today >= $yearStart && $today <= $year->end_date->toDateString() ? $today : $yearStart;

        $nursery = $school->schoolClasses()->where('code', 'NUR')->firstOrFail();
        $from = $nursery->sections()->where('name', 'A')->firstOrFail();
        $to = $nursery->sections()->where('name', 'B')->firstOrFail();
        $enrollment = DB::table('student_enrollments')->where('school_id', $schoolId)->where('academic_year_id', $year->id)
            ->where('school_class_section_id', $from->id)->orderBy('id')->first();
        if ($enrollment) {
            DB::table('student_enrollments')->where('id', $enrollment->id)->update(['school_class_section_id' => $to->id, 'updated_at' => now()]);
            StudentMovement::create(['school_id' => $schoolId, 'student_id' => $enrollment->student_id, 'movement_type' => 'internal_transfer',
                'effective_date' => $sampleDate, 'from_academic_year_id' => $year->id, 'to_academic_year_id' => $year->id,
                'from_school_class_id' => $nursery->id, 'to_school_class_id' => $nursery->id,
                'from_school_class_section_id' => $from->id, 'to_school_class_section_id' => $to->id,
                'from_academic_year_name' => $year->name, 'to_academic_year_name' => $year->name,
                'from_class_name' => $nursery->name, 'to_class_name' => $nursery->name,
                'from_section_name' => 'A', 'to_section_name' => 'B', 'from_roll_number' => $enrollment->roll_number,
                'to_roll_number' => $enrollment->roll_number, 'reason' => 'Sample section transfer', 'performed_by' => $admin->id]);
        }

        foreach ([['Public holiday', 'public'], ['Religious holiday', 'religious'], ['School holiday', 'school'],
            ['Winter break', 'winter'], ['Summer break', 'summer'], ['Other', 'other']] as [$name, $slug]) {
            $school->holidayCategories()->firstOrCreate(['slug' => $slug], ['name' => $name]);
        }
        $school->staffCategories()->firstOrCreate(['slug' => 'office'], ['name' => 'Office staff', 'is_teaching' => false]);
        $school->staffCategories()->firstOrCreate(['slug' => 'support'], ['name' => 'Support staff', 'is_teaching' => false]);
        $summer = $school->holidayCategories()->where('slug', 'summer')->firstOrFail();
        $winter = $school->holidayCategories()->where('slug', 'winter')->firstOrFail();
        $school->holidays()->create(['academic_year_id' => $year->id, 'holiday_category_id' => $summer->id,
            'title' => 'Summer break', 'start_date' => substr($yearStart, 0, 4).'-06-01', 'end_date' => substr($yearStart, 0, 4).'-07-31', 'recurrence' => 'once']);
        $school->holidays()->create(['academic_year_id' => $year->id, 'holiday_category_id' => $winter->id,
            'title' => 'Winter break', 'start_date' => substr($yearStart, 0, 4).'-12-24', 'end_date' => (intval(substr($yearStart, 0, 4)) + 1).'-01-05', 'recurrence' => 'once']);

        DB::table('school_timetable_settings')->insert(['school_id' => $schoolId, 'academic_year_id' => $year->id,
            'working_days' => json_encode([1, 2, 3, 4, 5]), 'created_at' => now(), 'updated_at' => now()]);
        $periods = [];
        foreach ([['Period 1', '08:30', '09:10'], ['Period 2', '09:15', '09:55'], ['Break', '09:55', '10:15'], ['Period 3', '10:15', '10:55']] as $index => [$label, $start, $end]) {
            $periods[] = SchoolTimetablePeriod::create(['school_id' => $schoolId, 'academic_year_id' => $year->id,
                'label' => $label, 'kind' => $label === 'Break' ? 'break' : 'lesson', 'start_time' => $start, 'end_time' => $end, 'position' => $index + 1]);
        }
        $assignments = DB::table('teaching_assignments')->where('school_id', $schoolId)->where('academic_year_id', $year->id)
            ->where('school_class_section_id', $from->id)->orderBy('id')->limit(3)->get();
        foreach (range(1, 5) as $day) {
            foreach ([0, 1, 3] as $offset => $periodIndex) {
                SchoolTimetableEntry::create(['school_id' => $schoolId, 'academic_year_id' => $year->id,
                    'school_class_section_id' => $from->id, 'school_timetable_period_id' => $periods[$periodIndex]->id,
                    'teaching_assignment_id' => $assignments[($offset + $day - 1) % $assignments->count()]->id,
                    'weekday' => $day, 'is_locked' => false]);
            }
        }

        $attendance = app(AttendanceService::class);
        $staffRows = $school->staffProfiles()->orderBy('id')->get()->map(fn ($staff, $i) => $this->attendanceRow($staff->id, $i))->all();
        $attendance->save($admin, 'staff', $sampleDate, $staffRows);
        $students = DB::table('student_enrollments')->where('school_id', $schoolId)->where('academic_year_id', $year->id)->orderBy('id')->get(['id']);
        foreach ($students->chunk(25) as $chunk) {
            $attendance->save($admin, 'student', $sampleDate, $chunk->values()->map(fn ($student, $i) => $this->attendanceRow($student->id, $i))->all());
        }

        $results = app(ResultService::class);
        $examDate = $sampleDate;
        $bands = [['label' => 'A', 'minimum_percent' => 80], ['label' => 'B', 'minimum_percent' => 65],
            ['label' => 'C', 'minimum_percent' => 50], ['label' => 'F', 'minimum_percent' => 0]];
        $exam = $results->saveExam($admin, ['name' => 'First term demonstration', 'academic_year_id' => $year->id,
            'exam_date' => $examDate, 'version' => 0, 'bands' => $bands]);
        $sections = DB::table('school_class_sections')->where('school_id', $schoolId)->orderBy('id')->pluck('id');
        foreach ($sections as $sectionId) {
            $subjectAssignments = DB::table('teaching_assignments')->where('school_id', $schoolId)->where('academic_year_id', $year->id)
                ->where('school_class_section_id', $sectionId)->orderBy('id')->limit(2)->get();
            foreach ($subjectAssignments as $subjectAssignment) {
                $assessment = $results->saveAssessment($admin, $exam, ['section_id' => $sectionId,
                    'subject_id' => $subjectAssignment->subject_id, 'maximum_marks' => 100, 'passing_marks' => 40]);
                $rows = DB::table('result_candidates')->where('assessment_id', $assessment)->orderBy('id')->get(['id'])
                    ->map(fn ($candidate, $i) => ['candidate_id' => $candidate->id, 'version' => 0,
                        'status' => 'scored', 'marks' => 56 + (($candidate->id + $i) % 39), 'remarks' => null])->all();
                if ($rows) {
                    $results->saveMarks($admin, $assessment, $rows, null);
                }
            }
        }
        $results->publish($admin, $exam, 1, 'publish', null);

        $draft = $results->saveExam($admin, ['name' => 'Practice assessment', 'academic_year_id' => $year->id,
            'exam_date' => $examDate, 'version' => 0, 'bands' => $bands]);
        $firstAssignment = DB::table('teaching_assignments')->where('school_id', $schoolId)->where('academic_year_id', $year->id)
            ->where('school_class_section_id', $from->id)->first();
        $assessment = $results->saveAssessment($admin, $draft, ['section_id' => $from->id,
            'subject_id' => $firstAssignment->subject_id, 'maximum_marks' => 50, 'passing_marks' => 20]);
        $candidateId = DB::table('result_candidates')->where('assessment_id', $assessment)->value('id');
        if ($candidateId) {
            $results->saveMarks($admin, $assessment, [['candidate_id' => $candidateId, 'version' => 0,
                'status' => 'scored', 'marks' => 36, 'remarks' => 'Sample draft result']], null);
        }
    }

    private function attendanceRow(int $personId, int $index): array
    {
        return ['person_id' => $personId, 'version' => 0, 'status' => $index % 9 === 0 ? 'absent' : ($index % 7 === 0 ? 'late' : 'present'),
            'check_in' => null, 'check_out' => null, 'notes' => null, 'reason' => null];
    }
}
