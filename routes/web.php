<?php

use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceReportController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\PromotionTransferController;
use App\Http\Controllers\SchoolApplicationController;
use App\Http\Controllers\SchoolBrandController;
use App\Http\Controllers\SchoolDashboardController;
use App\Http\Controllers\SchoolInvitationController;
use App\Http\Controllers\SchoolSetupController;
use App\Http\Controllers\SchoolStaffController;
use App\Http\Controllers\SchoolSubscriptionController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeachingAssignmentController;
use App\Http\Controllers\TimetableController;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'plans' => Plan::query()->where('is_active', true)->orderBy('price_pkr')->get(['id', 'name', 'description', 'price_pkr', 'duration_months', 'features']),
        'contact' => config('school.contact'),
    ]);
})->name('home');

Route::get('/verify/report/{school}/{exam}/{enrollment}/{digest}', [ResultController::class, 'verifyReport'])
    ->whereNumber(['school', 'exam', 'enrollment'])->where('digest', '[a-f0-9]{64}')->middleware('signed')->name('results.verify');

Route::get('/admin/login', fn () => Inertia::render('auth/Login', ['canResetPassword' => true, 'status' => session('status')]))->middleware('guest')->name('admin.login');
Route::get('/developer/login', fn () => Inertia::render('auth/Login', ['canResetPassword' => true, 'status' => session('status')]))->middleware('guest')->name('developer.login');

Route::get('/school-application', [SchoolApplicationController::class, 'create'])->name('school-application.create');
Route::post('/school-application', [SchoolApplicationController::class, 'store'])->middleware('throttle:5,1')->name('school-application.store');
Route::get('/school-application/received/{reference}', [SchoolApplicationController::class, 'received'])->name('school-application.received');
Route::get('/school-admin/invitation/{token}', [SchoolInvitationController::class, 'show'])->name('school-invitation.accept');
Route::post('/school-admin/invitation/{token}', [SchoolInvitationController::class, 'accept'])->middleware('throttle:5,1')->name('school-invitation.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/school-brand/logo', [SchoolBrandController::class, 'logo'])->middleware('role:school_admin,teacher,student')->name('school.brand.logo');
    Route::middleware('role:school_admin')->prefix('admin/school-settings')->name('admin.school-settings.')->controller(SchoolBrandController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'update')->name('update');
    });
    Route::prefix('admin/results')->middleware('role:school_admin')->name('admin.results.')->controller(ResultController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/report/{exam}/{enrollment}', 'reportPage')->whereNumber(['exam', 'enrollment'])->name('report');
        Route::post('/exams', 'saveExam')->name('exams.store');
        Route::put('/exams/{exam}', 'saveExam')->whereNumber('exam')->name('exams.update');
        Route::post('/exams/{exam}/subjects', 'saveAssessment')->whereNumber('exam')->name('subjects.store');
        Route::post('/exams/{exam}/subjects/import', 'importAssessments')->whereNumber('exam')->name('subjects.import');
        Route::post('/exams/{exam}/sync-students', 'syncExamStudents')->whereNumber('exam')->name('students.sync');
        Route::put('/exams/{exam}/subjects/{assessment}', 'saveAssessment')->whereNumber(['exam', 'assessment'])->name('subjects.update');
        Route::post('/subjects/{assessment}/sync', 'sync')->whereNumber('assessment')->name('subjects.sync');
        Route::post('/exams/{exam}/publication', 'publish')->whereNumber('exam')->name('publication');
        Route::delete('/setup/{kind}/{id}', 'destroy')->whereIn('kind', ['exam', 'assessment'])->whereNumber('id')->name('destroy');
        Route::get('/subjects/{assessment}/export', 'export')->whereNumber('assessment')->name('export');
        Route::get('/entries/{entry}/history', 'history')->whereNumber('entry')->name('history');
    });
    Route::prefix('results-api')->middleware('role:school_admin,teacher,student')->name('results.')->controller(ResultController::class)->group(function () {
        Route::get('/my-results', 'myResults')->name('mine');
        Route::get('/teaching', 'teacherAssessments')->name('teaching');
        Route::get('/subjects/{assessment}', 'register')->whereNumber('assessment')->name('register');
        Route::put('/subjects/{assessment}/marks', 'saveMarks')->whereNumber('assessment')->name('marks');
        Route::put('/reports/{exam}/{enrollment}', 'saveStudent')->whereNumber(['exam', 'enrollment'])->middleware('role:school_admin')->name('student.save');
        Route::get('/reports/{exam}/{enrollment}', 'report')->whereNumber(['exam', 'enrollment'])->name('report');
        Route::get('/corrections', 'requests')->name('corrections.index');
        Route::post('/entries/{entry}/corrections', 'requestCorrection')->whereNumber('entry')->middleware('throttle:20,1')->name('corrections.store');
        Route::post('/corrections/{correction}/review', 'reviewRequest')->whereNumber('correction')->name('corrections.review');
    });
    Route::middleware('role:school_admin')->prefix('admin/attendance/reports')->name('admin.attendance.reports.')->controller(AttendanceReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
    });
    Route::middleware('role:school_admin')->prefix('admin/attendance/leaves')->name('admin.attendance.leaves.')->controller(\App\Http\Controllers\AttendanceLeaveController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/people', 'people')->name('people');
        Route::post('/', 'store')->name('store');
        Route::post('/{leave}/cancel', 'cancel')->whereNumber('leave')->name('cancel');
    });
    Route::prefix('admin/attendance/{kind}')->whereIn('kind', ['staff', 'student'])->middleware('role:school_admin')->name('admin.attendance.')->controller(AttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::get('/export', 'export')->name('export');
        Route::get('/history/{person}', 'history')->whereNumber('person')->name('history');
        Route::delete('/{record}', 'destroy')->whereNumber('record')->name('destroy');
    });
    Route::get('/subscription', [SchoolSubscriptionController::class, 'show'])->middleware('role:school_admin,student,teacher')->name('subscription.show');
    Route::post('/subscription/renew', [SchoolSubscriptionController::class, 'store'])->middleware(['role:school_admin', 'throttle:5,1'])->name('subscription.renew');
    Route::get('/subscription/receipts/{renewal}', [SchoolSubscriptionController::class, 'receipt'])->middleware('role:school_admin')->name('subscription.receipt');
    Route::get('dashboard', fn () => Inertia::render('Dashboard'))->middleware('role:student,teacher')->name('dashboard');
    Route::get('/admin/dashboard', SchoolDashboardController::class)->middleware('role:school_admin')->name('admin.dashboard');
    Route::middleware('role:school_admin')->prefix('admin/students')->name('admin.students.')->controller(StudentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/admit', 'create')->name('create');
        Route::post('/guardian-lookup', 'lookupGuardian')->middleware('throttle:12,1')->name('guardian-lookup');
        Route::post('/', 'store')->name('store');
        Route::patch('/{student}/details', 'updateSection')->whereNumber('student')->name('details.update');
        Route::post('/{student}/portal-password', 'resetPortalPassword')->whereNumber('student')->name('portal-password.reset');
        Route::get('/{student}/photo', 'photo')->whereNumber('student')->name('photo');
        Route::put('/{student}', 'update')->whereNumber('student')->name('update');
        Route::delete('/{student}', 'archive')->whereNumber('student')->name('archive');
        Route::get('/{student}', 'show')->whereNumber('student')->name('show');
    });
    Route::middleware('role:school_admin')->prefix('admin/staff')->name('admin.staff.')->controller(SchoolStaffController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/add', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::patch('/{staff}/details', 'updateSection')->whereNumber('staff')->name('details.update');
        Route::post('/{staff}/portal-password', 'resetPassword')->whereNumber('staff')->name('password.reset');
        Route::get('/{staff}/photo', 'photo')->whereNumber('staff')->name('photo');
        Route::get('/{staff}/documents/{document}', 'document')->whereNumber('staff')->whereNumber('document')->name('documents.show');
        Route::delete('/{staff}', 'archive')->whereNumber('staff')->name('archive');
        Route::get('/{staff}', 'show')->whereNumber('staff')->name('show');
    });
    Route::middleware('role:school_admin')->prefix('admin/classes')->name('admin.classes.')->controller(SchoolSetupController::class)->group(function () {
        Route::get('/', 'classes')->name('index');
        Route::post('/', 'storeClass')->name('store');
        Route::put('/{schoolClass}', 'updateClass')->whereNumber('schoolClass')->name('update');
        Route::delete('/{schoolClass}', 'archiveClass')->whereNumber('schoolClass')->name('archive');
        Route::post('/{schoolClass}/sections', 'storeSection')->whereNumber('schoolClass')->name('sections.store');
        Route::patch('/{schoolClass}/sections/{section}', 'updateSection')->whereNumber('schoolClass')->whereNumber('section')->name('sections.update');
        Route::delete('/{schoolClass}/sections/{section}', 'archiveSection')->whereNumber('schoolClass')->whereNumber('section')->name('sections.archive');
    });
    Route::middleware('role:school_admin')->prefix('admin/subjects')->name('admin.subjects.')->controller(SubjectController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{subject}', 'update')->whereNumber('subject')->name('update');
        Route::patch('/{subject}/status', 'setStatus')->whereNumber('subject')->name('status');
    });
    Route::middleware('role:school_admin')->prefix('admin/teaching-assignments')->name('admin.teaching-assignments.')->controller(TeachingAssignmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'save')->name('save');
    });
    Route::middleware('role:school_admin')->prefix('admin/transfers')->name('admin.transfers.')->controller(PromotionTransferController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/promote', 'promote')->name('promote');
        Route::post('/within-school', 'transferWithinSchool')->name('within-school');
        Route::post('/transfer-out', 'transferOut')->name('transfer-out');
    });
    Route::middleware('role:school_admin')->prefix('admin/timetable')->name('admin.timetable.')->controller(TimetableController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/settings', 'saveSettings')->name('settings');
        Route::put('/targets', 'saveTargets')->name('targets');
        Route::post('/entries', 'saveEntry')->name('entries.store');
        Route::delete('/entries/{entry}', 'deleteEntry')->whereNumber('entry')->name('entries.destroy');
        Route::post('/generate', 'generate')->name('generate');
    });
    Route::get('/admin/pages/{page}', function (string $page) {
        if (in_array($page, ['attendance', 'staff-attendance'], true)) {
            return redirect()->route('admin.attendance.index', ['kind' => $page === 'attendance' ? 'student' : 'staff']);
        }
        if ($page === 'calendar') {
            return redirect()->route('admin.setup.index');
        }
        if ($page === 'classes') {
            return redirect()->route('admin.classes.index');
        }
        if ($page === 'staff') {
            return redirect()->route('admin.staff.index');
        }
        if ($page === 'admissions') {
            return redirect()->route('admin.students.index');
        }
        if ($page === 'subjects') {
            return redirect()->route('admin.subjects.index');
        }
        if ($page === 'transfers') {
            return redirect()->route('admin.transfers.index');
        }
        if ($page === 'timetable') {
            return redirect()->route('admin.timetable.index');
        }
        if ($page === 'settings') {
            return redirect()->route('admin.school-settings.index');
        }
        if ($page === 'attendance-reports') {
            return redirect()->route('admin.attendance.reports.index');
        }
        if (in_array($page, ['exams', 'marks', 'results'], true)) {
            return redirect()->route('admin.results.index', ['tab' => $page === 'results' ? 'reports' : 'register']);
        }

        $titles = [
            'students' => 'Students', 'parents' => 'Parents & guardians',
            'staff' => 'Staff & teachers', 'staff-attendance' => 'Staff attendance', 'transfers' => 'Promotion & transfers',
            'calendar' => 'Academic calendar', 'subjects' => 'Subjects', 'timetable' => 'Timetable',
            'attendance' => 'Student attendance', 'attendance-reports' => 'Attendance reports', 'exams' => 'Exams',
            'marks' => 'Enter marks', 'results' => 'Results & report cards', 'fees' => 'Fees & fee structure',
            'payments' => 'Invoices & payments', 'fee-reports' => 'Fee reports', 'communication' => 'Notices & messages',
            'library' => 'Library', 'transport' => 'Transport', 'hostel' => 'Hostel', 'inventory' => 'Inventory',
            'payroll' => 'Payroll', 'certificates' => 'Certificates', 'reports' => 'Reports', 'user-access' => 'User access',
            'audit-log' => 'Audit log', 'settings' => 'School settings', 'help' => 'Help & support',
        ];

        abort_unless(isset($titles[$page]), 404);
        $school = request()->user()->school()->firstOrFail();

        return Inertia::render('school-admin/ComingSoon', ['page' => $titles[$page], 'schoolName' => $school->name]);
    })->middleware('role:school_admin')->name('admin.pages.show');
    Route::middleware('role:school_admin')->prefix('admin/setup')->name('admin.setup.')->controller(SchoolSetupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/academic-years', 'storeAcademicYear')->name('academic-years.store');
        Route::put('/academic-years/{academicYear}', 'updateAcademicYear')->name('academic-years.update');
        Route::delete('/academic-years/{academicYear}', 'destroyAcademicYear')->name('academic-years.destroy');
        Route::post('/holidays', 'storeHoliday')->name('holidays.store');
        Route::post('/holidays/categories', 'storeHolidayCategory')->name('holidays.categories.store');
        Route::put('/holidays/{holiday}', 'updateHoliday')->whereNumber('holiday')->name('holidays.update');
        Route::delete('/holidays/{holiday}', 'destroyHoliday')->whereNumber('holiday')->name('holidays.destroy');
        Route::post('/classes', 'storeClass')->name('classes.store');
        Route::put('/classes/{schoolClass}', 'updateClass')->name('classes.update');
        Route::delete('/classes/{schoolClass}', 'archiveClass')->name('classes.archive');
    });
    Route::prefix('developer')->name('developer.')->middleware('role:platform_admin')->group(function () {
        Route::post('/emails/{delivery}/retry', [DeveloperController::class, 'retryEmail'])->middleware('throttle:10,1')->name('emails.retry');
        Route::post('/invitations/{invitation}/resend', [DeveloperController::class, 'resendInvitation'])->middleware('throttle:5,1')->name('invitations.resend');
        Route::post('/renewals/{renewal}/review', [SchoolSubscriptionController::class, 'review'])->name('renewals.review');
        Route::get('/renewals/{renewal}/receipt', [SchoolSubscriptionController::class, 'receipt'])->name('renewals.receipt');
        Route::get('/', [DeveloperController::class, 'dashboard'])->name('dashboard');
        Route::post('/plans', [DeveloperController::class, 'storePlan'])->name('plans.store');
        Route::put('/plans/{plan}', [DeveloperController::class, 'updatePlan'])->name('plans.update');
        Route::post('/schools', [DeveloperController::class, 'storeSchool'])->name('schools.store');
        Route::post('/applications/{application}/review', [DeveloperController::class, 'reviewPayment'])->name('applications.review');
        Route::get('/payments/{payment}/receipt', [DeveloperController::class, 'receipt'])->name('payments.receipt');
    });
});

Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
    ->middleware(['auth', 'throttle:6,1'])
    ->name('verification.send');

require __DIR__.'/settings.php';
