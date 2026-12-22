<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResultCheckController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\StudentAccessController;
use App\Http\Controllers\RecordingSheetController;
use App\Http\Controllers\StaffResultsController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/about', [SiteController::class, 'about'])->name('about');
Route::get('/history', [SiteController::class, 'history'])->name('history');
Route::get('/mission-vision', [SiteController::class, 'missionVision'])->name('mission');
Route::get('/academics', [SiteController::class, 'academics'])->name('academics');
Route::get('/academics/{slug}', [SiteController::class, 'programme'])->where('slug', '[A-Za-z0-9-]+')->name('academics.programme');
Route::get('/admissions', [SiteController::class, 'admissions'])->name('admissions');
Route::post('/admissions/apply', [SiteController::class, 'storeAdmissionApplication'])->middleware('throttle:contact')->name('admissions.apply');
Route::get('/leadership', [SiteController::class, 'leadership'])->name('leadership');
Route::get('/news', [SiteController::class, 'news'])->name('news.index');
Route::get('/news/{slug}', [SiteController::class, 'newsShow'])->where('slug', '[A-Za-z0-9-]+')->name('news.show');
Route::get('/events', [SiteController::class, 'events'])->name('events.index');
Route::get('/events/{slug}', [SiteController::class, 'eventShow'])->where('slug', '[A-Za-z0-9-]+')->name('events.show');
Route::get('/announcements', [SiteController::class, 'announcements'])->name('announcements.index');
Route::get('/gallery', [SiteController::class, 'gallery'])->name('gallery');
Route::get('/faq', [SiteController::class, 'faq'])->name('faq');
Route::get('/contact', [SiteController::class, 'contact'])->name('contact');
Route::post('/contact', [SiteController::class, 'storeContact'])->middleware('throttle:contact')->name('contact.send');
Route::post('/newsletter', [SiteController::class, 'subscribeNewsletter'])->middleware('throttle:contact')->name('newsletter.subscribe');
Route::get('/search', [SiteController::class, 'search'])->name('search');
Route::get('/payments/return', [PaymentController::class, 'providerReturn'])->name('payments.return');
// Uploaded pictures when the public/storage link is not available (XAMPP and some cheap hosts).
Route::get('/media/{path}', [\App\Http\Controllers\MediaController::class, 'show'])->where('path', '.*')->middleware('throttle:600,1')->name('media.show');
Route::get('/private-student-photo/{mediaAsset}', [\App\Http\Controllers\MediaController::class, 'sharedStudentPhoto'])
    ->whereNumber('mediaAsset')->middleware(['signed', 'throttle:120,1'])->name('media.student-photo.shared');
Route::middleware('auth')->get('/portal/private-student-photo/{mediaAsset}', [\App\Http\Controllers\MediaController::class, 'studentPhoto'])
    ->whereNumber('mediaAsset')->middleware('throttle:600,1')->name('media.student-photo');

Route::get('/portal', [PortalController::class, 'index'])->name('portal');
Route::get('/designed-by', [SiteController::class, 'credit'])->name('credit');
Route::get('/newsletter/unsubscribe/{subscriber}', [SiteController::class, 'unsubscribe'])->whereNumber('subscriber')->middleware('signed')->name('newsletter.unsubscribe');
Route::get('/check-result', [ResultCheckController::class, 'form'])->name('result-check');
Route::post('/check-result', [ResultCheckController::class, 'lookup'])->middleware('throttle:results')->name('result-check.lookup');
Route::get('/check-result/{student}/{term}', [ResultCheckController::class, 'report'])->whereNumber(['student', 'term'])->middleware(['signed', 'throttle:results'])->name('result-check.report');
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth')->name('login.submit');
    // One sign-in page per portal, each only for its own people.
    Route::get('/student/login', [AuthController::class, 'showPortal'])->defaults('portal', 'student')->name('login.student');
    Route::get('/parent/login', [AuthController::class, 'showPortal'])->defaults('portal', 'parent')->name('login.parent');
    Route::get('/staff/login', [AuthController::class, 'showPortal'])->defaults('portal', 'staff')->name('login.staff');
    Route::post('/student/login', [StudentAccessController::class, 'login'])->middleware('throttle:student-auth')->name('student.login');
    Route::post('/student-login', [StudentAccessController::class, 'login'])->middleware('throttle:student-auth');
    Route::post('/parent/login', [AuthController::class, 'login'])->defaults('portal', 'parent')->middleware('throttle:auth')->name('login.parent.submit');
    Route::post('/staff/login', [AuthController::class, 'login'])->defaults('portal', 'staff')->middleware('throttle:auth')->name('login.staff.submit');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:auth')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth')->name('password.update');
});
Route::middleware(['auth', 'portal.enabled'])->group(function (): void {
    Route::get('/portal/dashboard', [PortalController::class, 'dashboard'])->name('portal.dashboard');
    Route::get('/portal/search', [PortalController::class, 'search'])->name('portal.search');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/portal/account/password', [\App\Http\Controllers\AccountPasswordController::class, 'edit'])->name('account.password');
    Route::post('/portal/account/password', [\App\Http\Controllers\AccountPasswordController::class, 'update'])->middleware('throttle:auth')->name('account.password.update');
    Route::get('/portal/results/entry', fn () => redirect()->route('staff.results'))->middleware('role:Teacher,Results Admin,Super Admin')->name('results.entry');
    Route::post('/portal/results/entry', [ResultsController::class, 'store'])->middleware('role:Teacher,Results Admin,Super Admin')->name('results.store');
    Route::post('/portal/results/{result}/publish', [ResultsController::class, 'publish'])->middleware('permission:publish results')->name('results.publish');
    Route::get('/portal/results/{result}/report', [ResultsController::class, 'report'])->name('results.report');
    Route::get('/portal/reports/{student}/{term}', [ReportController::class, 'show'])->whereNumber(['student', 'term'])->name('reports.show');
    Route::middleware('role:Teacher,Results Admin,Super Admin')->prefix('portal/staff')->name('staff.')->group(function (): void {
        Route::get('/results', [StaffResultsController::class, 'home'])->name('results');
        Route::get('/results/class', [StaffResultsController::class, 'students'])->name('results.class');
        Route::get('/results/archive', [StaffResultsController::class, 'archive'])->name('results.archive');
        Route::get('/results/broadsheet', [StaffResultsController::class, 'broadsheet'])->name('results.broadsheet');
        Route::post('/results/publish', [StaffResultsController::class, 'publishClass'])->middleware('permission:publish results')->name('results.publish-class');
        Route::post('/results/unpublish', [StaffResultsController::class, 'unpublishClass'])->middleware('permission:publish results')->name('results.unpublish-class');
        Route::get('/results/student/{student}', [StaffResultsController::class, 'studentSheet'])->whereNumber('student')->name('results.student');
        Route::post('/results/student/{student}', [StaffResultsController::class, 'saveStudentSheet'])->whereNumber('student')->name('results.student.save');
        Route::get('/results/subject/{assignment}', [StaffResultsController::class, 'subjectSheet'])->whereNumber('assignment')->name('results.subject');
        Route::post('/results/subject/{assignment}', [StaffResultsController::class, 'saveSubjectSheet'])->whereNumber('assignment')->name('results.subject.save');
        Route::get('/results/subject/{assignment}/sheet.xlsx', [RecordingSheetController::class, 'xlsx'])->whereNumber('assignment')->name('results.subject.xlsx');
        Route::get('/results/subject/{assignment}/sheet.pdf', [RecordingSheetController::class, 'pdf'])->whereNumber('assignment')->name('results.subject.pdf');
        Route::post('/results/subject/{assignment}/upload', [RecordingSheetController::class, 'upload'])->whereNumber('assignment')->middleware('throttle:20,1')->name('results.subject.upload');
    });
    Route::get('/portal/receipts/{receipt}', [\App\Http\Controllers\ReceiptController::class, 'show'])->name('receipts.show');
    Route::get('/portal/finance/report', [\App\Http\Controllers\FinanceReportController::class, 'show'])->middleware('permission:manage payments')->name('finance.report');
    Route::get('/finance/history', fn () => redirect(\App\Filament\Pages\PaymentHistory::getUrl()))->middleware('permission:manage payments')->name('finance.history');
    Route::post('/portal/fees/{assignment}/checkout/{gateway}', [PaymentController::class, 'checkout'])->where('gateway', 'paystack|flutterwave|moniepoint')->middleware('throttle:payment-initiation')->name('payments.checkout');
});

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

// One-segment CMS pages are deliberately last so they cannot shadow system or collection routes.
Route::get('/{slug}', [SiteController::class, 'page'])->where('slug', '[A-Za-z0-9-]+')->name('pages.show');
