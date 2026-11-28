<?php

namespace App\Services;

class TimetableDraftGenerator
{
    /**
     * Greedy multi-pass scheduler. Hard constraints are never relaxed; when a
     * school is over capacity, the best partial draft is returned for review.
     */
    public function generate(array $days, array $periodIds, array $assignments, array $lockedEntries): array
    {
        $best = [];
        $bestCount = -1;
        $lockedSectionSlots = [];
        $lockedTeacherSlots = [];
        $lockedAssignmentCounts = [];

        foreach ($lockedEntries as $entry) {
            $key = $entry['weekday'].'-'.$entry['period_id'];
            $lockedSectionSlots[$entry['section_id']][$key] = true;
            if ($entry['teacher_id']) $lockedTeacherSlots[$entry['teacher_id']][$key] = true;
            $lockedAssignmentCounts[$entry['assignment_id']] = ($lockedAssignmentCounts[$entry['assignment_id']] ?? 0) + 1;
        }

        for ($attempt = 0; $attempt < 80; $attempt++) {
            $sectionSlots = $lockedSectionSlots;
            $teacherSlots = $lockedTeacherSlots;
            $subjectDays = [];
            $teacherDayLoads = [];
            $placed = [];
            $tasks = [];

            foreach ($assignments as $assignment) {
                if (! $assignment['teacher_id'] || $assignment['target'] < 1) continue;
                $remaining = max(0, $assignment['target'] - ($lockedAssignmentCounts[$assignment['id']] ?? 0));
                for ($repeat = 0; $repeat < $remaining; $repeat++) {
                    $tasks[] = $assignment + ['repeat' => $repeat];
                }
            }

            // Constrained assignments (fewest usable weekly slots first) reduce dead ends.
            usort($tasks, fn (array $a, array $b) => ($a['section_id'] <=> $b['section_id']) ?: ($a['teacher_id'] <=> $b['teacher_id']));
            if ($attempt > 0) shuffle($tasks);

            foreach ($tasks as $task) {
                $candidates = [];
                foreach ($days as $day) {
                    foreach ($periodIds as $periodId) {
                        $key = $day.'-'.$periodId;
                        if (isset($sectionSlots[$task['section_id']][$key]) || isset($teacherSlots[$task['teacher_id']][$key])) continue;

                        $sameSubjectToday = $subjectDays[$task['section_id']][$task['subject_id']][$day] ?? 0;
                        $teacherLoad = $teacherDayLoads[$task['teacher_id']][$day] ?? 0;
                        $candidates[] = [
                            'weekday' => $day,
                            'period_id' => $periodId,
                            'score' => ($sameSubjectToday * 100) + (max(0, $teacherLoad - 3) * 12) + random_int(0, 20),
                        ];
                    }
                }

                usort($candidates, fn (array $a, array $b) => $a['score'] <=> $b['score']);
                if (! isset($candidates[0])) continue;
                $candidate = $candidates[0];
                $key = $candidate['weekday'].'-'.$candidate['period_id'];
                $sectionSlots[$task['section_id']][$key] = true;
                $teacherSlots[$task['teacher_id']][$key] = true;
                $subjectDays[$task['section_id']][$task['subject_id']][$candidate['weekday']] = ($subjectDays[$task['section_id']][$task['subject_id']][$candidate['weekday']] ?? 0) + 1;
                $teacherDayLoads[$task['teacher_id']][$candidate['weekday']] = ($teacherDayLoads[$task['teacher_id']][$candidate['weekday']] ?? 0) + 1;
                $placed[] = [
                    'section_id' => $task['section_id'],
                    'assignment_id' => $task['id'],
                    'teacher_id' => $task['teacher_id'],
                    'weekday' => $candidate['weekday'],
                    'period_id' => $candidate['period_id'],
                ];
            }

            if (count($placed) > $bestCount) {
                $best = $placed;
                $bestCount = count($placed);
            }
            if ($bestCount >= count($tasks)) break;
        }

        return $best;
    }
}
