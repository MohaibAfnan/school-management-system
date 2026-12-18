<?php

namespace App\Services;

use App\Models\{ClassTeacherAssignment, SchoolStaffProfile, StaffAttendanceRecord, StudentAttendanceRecord, StudentEnrollment, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public const STATUSES = ['present', 'absent', 'late', 'excused', 'half_day', 'leave'];

    public function model(string $kind): string
    {
        return match ($kind) {
            'staff' => StaffAttendanceRecord::class,
            'student' => StudentAttendanceRecord::class,
            default => abort(404),
        };
    }

    public function person(User $actor, string $kind, int $id): mixed
    {
        abort_unless($actor->is_active && $actor->school_id, 403);
        $person = ($kind === 'staff' ? SchoolStaffProfile::query() : StudentEnrollment::with('academicYear', 'student'))
            ->where('school_id', $actor->school_id)->findOrFail($id);
        if (! $actor->hasRole('school_admin')) {
            abort_unless($kind === 'student' && $actor->hasRole('teacher') && ClassTeacherAssignment::query()
                ->where('school_id', $actor->school_id)->where('academic_year_id', $person->academic_year_id)
                ->where('school_class_section_id', $person->school_class_section_id)
                ->whereHas('teacher', fn ($q) => $q->where('user_id', $actor->id))->exists(), 403);
        }
        return $person;
    }

    public function save(User $actor, string $kind, string $date, array $rows): void
    {
        DB::transaction(function () use ($actor, $kind, $date, $rows) {
            foreach ($rows as $index => $row) {
                $person = $this->person($actor, $kind, $row['person_id']);
                if ($kind === 'student' && ! $person->school_class_section_id) {
                    throw ValidationException::withMessages(['records' => 'Assign the student to a class section before recording attendance.']);
                }
                $record = $this->model($kind)::withTrashed()->where('school_id', $actor->school_id)
                    ->where('person_id', $person->id)->where('attendance_date', $date)->lockForUpdate()->first();
                if ($record?->attendance_leave_id && ! $record->trashed()) {
                    throw ValidationException::withMessages(['records' => 'This day is covered by approved leave. Cancel the leave before changing its attendance.']);
                }
                if ($row['status'] === 'leave') {
                    throw ValidationException::withMessages(['records' => 'Create leave from Leave management so its dates and reason are recorded.']);
                }
                if (($record?->version ?? 0) !== (int) $row['version']) {
                    throw ValidationException::withMessages(['records' => 'Attendance changed in another session. Refresh the register before saving.']);
                }
                if (! $record) {
                    if ($kind === 'student') {
                        $yearStart = $person->academicYear->start_date->toDateString();
                        $yearEnd = $person->academicYear->end_date->toDateString();
                        if ($date < $yearStart || $date > $yearEnd) {
                            throw ValidationException::withMessages(['records' => "Choose a date within the student's academic year ($yearStart to $yearEnd)."]);
                        }
                        $admissionDate = $person->student->admission_date?->toDateString();
                        if ($admissionDate && $date < $admissionDate) {
                            throw ValidationException::withMessages(['records' => "Attendance cannot be recorded before the student's admission date ($admissionDate)."]);
                        }
                    } elseif ($person->hire_date && $date < $person->hire_date->toDateString()) {
                        throw ValidationException::withMessages(['records' => "Attendance cannot be recorded before the staff member's hire date ({$person->hire_date->toDateString()})."]);
                    }
                    if ($person->status !== 'active') {
                        throw ValidationException::withMessages(['records' => 'New attendance can only be marked for active people.']);
                    }
                }
                if (! empty($row['check_out']) && (empty($row['check_in']) || $row['check_out'] <= $row['check_in'])) {
                    throw ValidationException::withMessages(["records.$index.check_out" => 'Check-out must be later than check-in on the same day.']);
                }
                if ($row['status'] === 'absent' && (! empty($row['check_in']) || ! empty($row['check_out']))) {
                    throw ValidationException::withMessages(['records' => 'Absent attendance cannot have arrival or departure times.']);
                }
                if (! in_array($row['status'], ['excused', 'half_day'], true) && ! empty($row['check_out'])) {
                    throw ValidationException::withMessages(["records.$index.check_out" => 'Departure time is only available for Excused or Half day attendance.']);
                }
                $before = $record?->only(['status', 'check_in', 'check_out', 'notes', 'version', 'deleted_at']);
                $oldIn = substr((string) ($record?->check_in ?? ''), 0, 5);
                $oldOut = substr((string) ($record?->check_out ?? ''), 0, 5);
                $newIn = substr((string) ($row['check_in'] ?? ''), 0, 5);
                $newOut = substr((string) ($row['check_out'] ?? ''), 0, 5);
                $newNotes = ($row['notes'] ?? null) === '' ? null : ($row['notes'] ?? null);
                $oldNotes = $record?->notes === '' ? null : $record?->notes;
                $routineTimeCompletion = $record && ! $record->trashed() && $date === now('Asia/Karachi')->toDateString()
                    && $row['status'] === $record->status && $newNotes === $oldNotes
                    && ($oldIn === '' || $oldIn === $newIn) && ($oldOut === '' || $oldOut === $newOut)
                    && (($oldIn === '' && $newIn !== '') || ($oldOut === '' && $newOut !== ''));
                $routineEarlyDeparture = $record && ! $record->trashed() && $date === now('Asia/Karachi')->toDateString()
                    && in_array($record->status, ['present', 'late'], true)
                    && in_array($row['status'], ['excused', 'half_day'], true)
                    && $newNotes === $oldNotes
                    && $oldIn !== '' && $newIn === $oldIn && $oldOut === '' && $newOut !== '';
                if ($record && empty($row['reason']) && ! $routineTimeCompletion && ! $routineEarlyDeparture) {
                    throw ValidationException::withMessages(['records' => 'Enter a reason when correcting or restoring saved attendance.']);
                }
                // Restoring a deleted mark keeps the original creation time and creator.
                $values = collect($row)->only(['status', 'check_in', 'check_out', 'notes'])->all();
                $values['notes'] = $newNotes;
                $values += ['updated_by' => $actor->id, 'version' => ($record?->version ?? 0) + 1, 'deleted_at' => null, 'attendance_leave_id' => null];
                if ($record) {
                    $record->update($values);
                } else {
                    $record = $this->model($kind)::create($values + ['school_id' => $actor->school_id, 'person_id' => $person->id,
                        'attendance_date' => $date, 'created_by' => $actor->id]
                        + ($kind === 'student' ? ['section_id' => $person->school_class_section_id] : []));
                }
                $this->audit($actor, $kind, $record, $before ? 'updated' : 'created', $before,
                    $routineEarlyDeparture ? 'Early departure recorded' : ($routineTimeCompletion ? 'Completed arrival / departure times' : ($row['reason'] ?? null)));
            }
        });
    }

    public function delete(User $actor, string $kind, int $id, int $version, string $reason): void
    {
        DB::transaction(function () use ($actor, $kind, $id, $version, $reason) {
            $record = $this->model($kind)::where('school_id', $actor->school_id)->lockForUpdate()->findOrFail($id);
            if ($record->attendance_leave_id) {
                throw ValidationException::withMessages(['records' => 'Cancel the approved leave before clearing this attendance mark.']);
            }
            $this->person($actor, $kind, $record->person_id);
            abort_unless($actor->hasRole('school_admin') || ($record->created_by === $actor->id && now()->lt($record->created_at->addSeconds(60))), 403,
                'The one-minute deletion window has ended. Ask your school administrator.');
            if ($record->version !== $version) {
                throw ValidationException::withMessages(['records' => 'This record has changed. Refresh before deleting it.']);
            }
            $before = $record->only(['status', 'check_in', 'check_out', 'notes', 'version']);
            $record->update(['version' => $version + 1, 'updated_by' => $actor->id]);
            $record->delete();
            $this->audit($actor, $kind, $record, 'deleted', $before, $reason);
        });
    }

    private function audit(User $actor, string $kind, mixed $record, string $action, ?array $before, ?string $reason): void
    {
        DB::table('attendance_changes')->insert(['school_id' => $actor->school_id, $kind.'_record_id' => $record->id,
            'actor_id' => $actor->id, 'action' => $action, 'before' => $before ? json_encode($before) : null,
            'after' => json_encode($record->only(['status', 'check_in', 'check_out', 'notes', 'version', 'deleted_at'])),
            'reason' => $reason, 'created_at' => now()]);
    }
}
