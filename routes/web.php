<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BreakdownController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JenisKapalController;
use App\Http\Controllers\JenisMtoController;
use App\Http\Controllers\LokasiController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialRequestController;
use App\Http\Controllers\MtoController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SisaMtoController;
use App\Http\Controllers\SummaryController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/dashboard'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Semua role (read-only)
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/summary', [SummaryController::class, 'index']);
    Route::get('/summary/{project}/print', [SummaryController::class, 'print']);
    Route::patch('/summary/{project}/status', [SummaryController::class, 'updateStatus']);
    Route::get('/material-requests', [MaterialRequestController::class, 'index']);
    Route::get('/breakdown', [BreakdownController::class, 'index']);
    Route::get('/breakdown/{project}/print', [BreakdownController::class, 'print']);
    Route::get('/sisa-mto', [SisaMtoController::class, 'index']);
    Route::get('/material-requests/print', [MaterialRequestController::class, 'print']);

    // mto
    Route::redirect('/mto', '/mto/breakdown');
    Route::get('/mto/breakdown', [MtoController::class, 'index']);
    Route::get('/mto/actual', [MtoController::class, 'actual']);
    Route::post('/mto/revisions', [MtoController::class, 'store']);
    Route::post('/mto/actual/revisions', [MtoController::class, 'storeActual']);
    Route::post('/mto/revisions/{revision}/activate', [MtoController::class, 'activate']);
    Route::get('/mto/revisions/{revision}/print', [MtoController::class, 'print']);
    Route::get('/mto/modal/{project}/{tipe}', [MtoController::class, 'modalData'])
        ->whereIn('tipe', ['actual', 'breakdown']);
    Route::get('/mto/revisions/{revision}/items', [MtoController::class, 'items']);

    // Kelola user: superadmin saja
    Route::middleware('role:superadmin')->group(function () {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        // Log aktivitas
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
        // Approval perubahan request material
        Route::post('/material-requests/approvals/{edit}/approve', [MaterialRequestController::class, 'approve']);
        Route::post('/material-requests/approvals/{edit}/reject', [MaterialRequestController::class, 'reject']);

        Route::post('/mto/approvals/{edit}/approve', [MtoController::class, 'approve']);
        Route::post('/mto/approvals/{edit}/reject', [MtoController::class, 'reject']);
    });

    // Master data + MTO: project (superadmin otomatis lolos)
    Route::middleware('role:project')->group(function () {
        Route::resource('projects', ProjectController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('materials', MaterialController::class)->except(['show', 'create', 'edit']);
        Route::resource('panels', PanelController::class)->except(['show', 'create', 'edit']);
        Route::resource('jenis-kapal', JenisKapalController::class)
            ->parameters(['jenis-kapal' => 'jenisKapal'])
            ->except(['show', 'create', 'edit']);
        Route::resource('jenis-mto', JenisMtoController::class)
            ->parameters(['jenis-mto' => 'jenisMto'])
            ->except(['show', 'create', 'edit']);
        Route::resource('lokasi', LokasiController::class)->except(['show', 'create', 'edit']);

    });

    // Buat request: project + production (superadmin otomatis lolos), store tidak boleh
    Route::middleware('role:project,production')->group(function () {
        Route::get('/material-requests/create', [MaterialRequestController::class, 'create']);
        Route::post('/material-requests', [MaterialRequestController::class, 'store']);

        // Edit request (user biasa jadi pengajuan, superadmin langsung)
        Route::get('/material-requests/{materialRequest}/edit', [MaterialRequestController::class, 'edit']);
        Route::post('/material-requests/{materialRequest}/edit', [MaterialRequestController::class, 'update']);

        Route::get('/mto/revisions/{revision}/edit', [MtoController::class, 'edit']);
        Route::post('/mto/revisions/{revision}/edit', [MtoController::class, 'update']);

        Route::get('/mto/revisions/{revision}/edit', [MtoController::class, 'edit']);
        Route::post('/mto/revisions/{revision}/edit', [MtoController::class, 'update']);
    });
});
