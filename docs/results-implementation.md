# Results module

## Admin workflow

Open `/admin/results` through **Results & report cards** in the sidebar.
1. Choose an academic year, then use the four-step exam setup: details and grades, classes and sections, existing subjects and per-subject marks, and review. Creation saves the exam and its registers together.
2. Start from **Student results**. Filter by class and section together, subject, completion/outcome, or student name/roll number. Sort and choose a page size. Open the whole student row to edit every subject and preview the report as marks change.
3. Eligible active enrollments are captured as candidates, including students admitted on the exam date. In a draft exam, **Add newly enrolled students** checks every exam subject and adds missing candidates without deleting marks or history. Students admitted after the exam date stay excluded.
4. Save student results explicitly. **Class marks** provides a simple class → section → subject selector for entering one subject across a class. Corrections require a reason. A version check rejects stale updates and bulk writes are transactional.
5. Preview individual report cards, print/save PDF through the browser, or export a subject register as CSV.
6. Publish only when every subject has a consistent candidate roster and complete results. Withdraw publication with a reason when necessary.
7. Review teacher-forwarded correction requests and approve only the requested fields needed.
8. Remove an unwanted subject from a draft exam with a reason. If it has saved marks, the subject is hidden from reports while its candidates, results, and audit history are retained. Fetch the subject again to restore it. Withdraw a published exam before changing its subjects.

## Normalized storage

- `result_exams`: school/year exam session and draft/published state.
- `result_grade_bands`: this exam's grading thresholds, including 0%.
- `result_assessments`: section/subject with maximum and passing marks; `deleted_at` hides a removed subject while keeping saved history.
- `result_candidates`: assessment-to-enrollment roster preserved across later placements.
- `result_entries`: one versioned result per candidate, without duplicating student or guardian identity.
- `result_correction_requests`: request workflow plus the single current approval, exact allowed fields, expected version, expiry and consumption.
- `result_changes`: actor, reason, previous values and new values; previous approval decisions and grading changes remain here.

Composite foreign keys enforce matching school/year references. Uniqueness prevents duplicate exam names, assessments, candidates and entries. Setup controls preserve saved result history when a subject is removed. Academic years containing exams cannot be deleted or narrowed to exclude their exams.

## Access and correction policy

- School administrators manage their own school's results.
- Teachers must have the exact active subject/section/year assignment.
- First submission starts a server-timed 60-second window. A teacher gets **one** self-correction strictly before 60 seconds, only while the exam is draft. A second correction, another teacher's entry, or a published exam requires approval.
- Students can read only their own published reports and submit correction requests on their own entries.
- The assigned teacher forwards or rejects the request. Only forwarded requests reach administrator approval.
- Approval is restricted to requested fields (`marks`, `status`, `remarks`), the forwarding teacher and the current entry version. It expires after 24 hours and is consumed once in the same transaction as the correction. An admin can revoke or renew it.
- Absent scores count as zero; exempt subjects are excluded from totals. Every non-exempt subject must meet its own pass mark. Incomplete reports have no overall grade.

## Frontend and backend

- `resources/js/pages/school-admin/Results.vue`: main Results workspace, subject register, grading and correction inbox.
- `resources/js/components/ResultSetupDialog.vue`: guided four-step exam setup.
- `resources/js/components/ResultStudentList.vue`: searchable and filterable student directory.
- `resources/js/components/StudentResultEditor.vue`: whole-student editor with live result preview and explicit save.
- `resources/js/pages/school-admin/ResultReport.vue`: printable report card.
- `app/Http/Controllers/ResultController.php`: validation, tenant-filtered queries and responses.
- `app/Services/ResultService.php`: transactions, authorization, publication and correction rules.
- `database/migrations/2026_12_16_000000_create_school_results.php` and `2026_12_16_010000_allow_safe_exam_subject_removal.php`: additive schema.
- `tests/Feature/ResultsTest.php`: isolated lifecycle, privacy, deadline, approval and calculation checks.

## Future app integration

JSON endpoints under `/results-api` support teaching assignments, paginated registers, marks writes, own published reports and correction requests/review. They currently use the web session, verified account, subscription middleware and CSRF protection. Native mobile authentication and the teacher/student app screens are future work; these endpoints are not yet a bearer-token mobile API.

- GET `/results-api/teaching`
- GET `/results-api/subjects/{assessment}`
- PUT `/results-api/subjects/{assessment}/marks` (records include candidate_id, version, status, marks, remarks, optional approval_id)
- GET `/results-api/my-results`
- GET `/results-api/reports/{exam}/{enrollment}`
- GET `/results-api/corrections`
- POST `/results-api/entries/{entry}/corrections` (explanation, fields)
- POST `/results-api/corrections/{correction}/review` (action, note, fields for approval)
