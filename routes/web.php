<?php

use App\Http\Controllers\CoverLetterInstructionsController;
use App\Http\Controllers\CoverLetterTemplateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobOfferApplicationAnswersController;
use App\Http\Controllers\JobOfferController;
use App\Http\Controllers\JobOfferCoverLetterController;
use App\Http\Controllers\JobSearchRunController;
use App\Http\Controllers\JobSourceController;
use App\Http\Controllers\JobTypeController;
use App\Http\Controllers\SearchSettingsController;
use App\Models\JobSource;
use App\Models\JobType;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

Route::get('/login', function (): Response {
    Inertia::clearHistory();

    return Inertia::render('auth/Login');
})->middleware('guest')->name('login');

Route::middleware('auth')->group(function (): void {
    Route::get('/', DashboardController::class)
        ->can('viewAny', JobType::class)->name('home');

    Route::get('/offers', [JobOfferController::class, 'index'])->name('job-offers.index');
    Route::get('/offers/{jobOffer}', [JobOfferController::class, 'show'])
        ->middleware(SetCacheHeaders::using(['private', 'no_store']))
        ->can('view', 'jobOffer')->name('job-offers.show');
    Route::patch('/offers/{jobOffer}/review', [JobOfferController::class, 'updateReview'])
        ->can('update', 'jobOffer')->name('job-offers.review.update');
    Route::patch('/offers/{jobOffer}/application', [JobApplicationController::class, 'update'])
        ->can('update', 'jobOffer')->name('job-offers.application.update');
    Route::post('/offers/{jobOffer}/application-answers', JobOfferApplicationAnswersController::class)
        ->can('update', 'jobOffer')->name('job-offers.application-answers.store');
    Route::post('/offers/{jobOffer}/cover-letter/generate', [JobOfferCoverLetterController::class, 'generate'])
        ->can('update', 'jobOffer')->name('job-offers.cover-letter.generate');
    Route::get('/offers/{jobOffer}/cover-letter/text', [JobOfferCoverLetterController::class, 'text'])
        ->can('view', 'jobOffer')->name('job-offers.cover-letter.text');
    Route::get('/offers/{jobOffer}/cover-letter/pdf', [JobOfferCoverLetterController::class, 'download'])
        ->can('view', 'jobOffer')->name('job-offers.cover-letter.pdf');

    Route::get('/settings', [SearchSettingsController::class, 'edit'])
        ->middleware(SetCacheHeaders::using(['private', 'no_store']))->name('settings.edit');
    Route::put('/settings', [SearchSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/models/{agent}', [SearchSettingsController::class, 'refreshModels'])
        ->name('settings.models.refresh');
    Route::put('/settings/application-profile', [SearchSettingsController::class, 'updateApplicationProfile'])
        ->name('settings.application-profile.update');
    Route::put('/settings/cover-letter-instructions', CoverLetterInstructionsController::class)
        ->name('settings.instructions.update');
    Route::post('/settings/cover-letter-template', [CoverLetterTemplateController::class, 'store'])
        ->name('settings.template.store');
    Route::get('/settings/cover-letter-template/preview', [CoverLetterTemplateController::class, 'preview'])
        ->name('settings.template.preview');

    Route::resource('job-sources', JobSourceController::class)
        ->parameters(['job-sources' => 'jobSource'])
        ->only(['index', 'create', 'store', 'edit', 'update'])
        ->middlewareFor('index', Authorize::using('viewAny', JobSource::class))
        ->middlewareFor(['create', 'store'], Authorize::using('create', JobSource::class))
        ->middlewareFor(['edit', 'update'], Authorize::using('update', 'jobSource'));

    Route::resource('job-types', JobTypeController::class)
        ->parameters(['job-types' => 'jobType'])
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor('index', Authorize::using('viewAny', JobType::class))
        ->middlewareFor(['create', 'store'], Authorize::using('create', JobType::class))
        ->middlewareFor(['edit', 'update'], Authorize::using('update', 'jobType'))
        ->middlewareFor('destroy', Authorize::using('delete', 'jobType'));
    Route::get('search-runs/{jobSearchRun}', [JobSearchRunController::class, 'show'])
        ->can('view', 'jobSearchRun')->name('job-search-runs.show');
    Route::post('job-types/{jobType}/search-runs', [JobSearchRunController::class, 'store'])
        ->can('search', 'jobType')->name('job-types.search-runs.store');

    Route::patch('job-types/{jobType}/move', [JobTypeController::class, 'move'])
        ->can('update', 'jobType')->name('job-types.move');
    Route::patch('job-types/{jobType}/restore', [JobTypeController::class, 'restore'])
        ->withTrashed()->can('restore', 'jobType')->name('job-types.restore');
});
