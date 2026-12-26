<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BeritaAcaraController;
use App\Http\Controllers\BreakdownController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JenisKapalController;
use App\Http\Controllers\JenisMtoController;
use App\Http\Controllers\LogActivityController;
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

/*
|--------------------------------------------------------------------------
| Guest
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

/*
|--------------------------------------------------------------------------
| Login wajib
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    /* ---------- Semua role ---------- */

    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Summary
    Route::get('/summary', [SummaryController::class, 'index']);
    Route::get('/summary/{project}/print', [SummaryController::class, 'print']);
    Route::patch('/summary/{project}/status', [SummaryController::class, 'updateStatus']);

    // Breakdown
    Route::get('/breakdown', [BreakdownController::class, 'index']);
    Route::get('/breakdown/{project}/print', [BreakdownController::class, 'print']);

    // Sisa MTO
    Route::get('/sisa-mto', [SisaMtoController::class, 'index']);
    Route::get('/sisa-mto/print', [SisaMtoController::class, 'print']);

    // Isi popup Log Activity
    Route::get('/log-activity', [LogActivityController::class, 'index']);

    // Urutan penting: /print-banyak, /create, dan route JSON harus sebelum /{beritaAcara}
    Route::get('/berita-acara/print-banyak', [BeritaAcaraController::class, 'printBanyak']);
    Route::get('/berita-acara', [BeritaAcaraController::class, 'index']);
    Route::get('/berita-acara/create', [BeritaAcaraController::class, 'create']);
    Route::get('/berita-acara/lookup', [BeritaAcaraController::class, 'lookup']);
    Route::get('/berita-acara/materials/{project}', [BeritaAcaraController::class, 'materials']);
    Route::post('/berita-acara', [BeritaAcaraController::class, 'store']);
    Route::get('/berita-acara/{beritaAcara}', [BeritaAcaraController::class, 'show']);

    // Material Request (lihat)
    Route::get('/material-requests', [MaterialRequestController::class, 'index']);
    Route::get('/material-requests/print', [MaterialRequestController::class, 'print']);

    // MTO
    Route::redirect('/mto', '/mto/breakdown');
    Route::get('/mto/breakdown', [MtoController::class, 'index']);
    Route::get('/mto/actual', [MtoController::class, 'actual']);
    Route::post('/mto/revisions', [MtoController::class, 'store']);
    Route::post('/mto/actual/revisions', [MtoController::class, 'storeActual']);
    Route::post('/mto/revisions/{revision}/activate', [MtoController::class, 'activate']);
    Route::get('/mto/revisions/{revision}/print', [MtoController::class, 'print']);
    Route::get('/mto/revisions/{revision}/items', [MtoController::class, 'items']);
    Route::get('/mto/modal/{project}/{tipe}', [MtoController::class, 'modalData'])
        ->whereIn('tipe', ['actual', 'breakdown']);

    /* ---------- Superadmin saja ---------- */

    Route::middleware('role:superadmin')->group(function () {

        // Hapus Berita Acara
        Route::delete('/berita-acara/{beritaAcara}', [BeritaAcaraController::class, 'destroy']);

        // User dan log aktivitas
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);

        // Approval perubahan request material
        Route::post('/material-requests/approvals/{edit}/approve', [MaterialRequestController::class, 'approve']);
        Route::post('/material-requests/approvals/{edit}/reject', [MaterialRequestController::class, 'reject']);

        // Approval perubahan MTO
        Route::post('/mto/approvals/{edit}/approve', [MtoController::class, 'approve']);
        Route::post('/mto/approvals/{edit}/reject', [MtoController::class, 'reject']);

        // Master data
        Route::post('/materials/bulk', [MaterialController::class, 'storeBulk']);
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

    /* ---------- Project (superadmin otomatis lolos) ---------- */

    Route::middleware('role:project')->group(function () {
        Route::resource('projects', ProjectController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    /* ---------- Project + Production (superadmin otomatis lolos) ---------- */

    Route::middleware('role:project,production')->group(function () {
        // Buat dan edit request (user biasa jadi pengajuan, superadmin langsung)
        Route::get('/material-requests/create', [MaterialRequestController::class, 'create']);
        Route::post('/material-requests', [MaterialRequestController::class, 'store']);
        Route::get('/material-requests/{materialRequest}/edit', [MaterialRequestController::class, 'edit']);
        Route::post('/material-requests/{materialRequest}/edit', [MaterialRequestController::class, 'update']);

        // Edit revisi MTO (jadi pengajuan, menunggu approval superadmin)
        Route::get('/mto/revisions/{revision}/edit', [MtoController::class, 'edit']);
        Route::post('/mto/revisions/{revision}/edit', [MtoController::class, 'update']);
    });
});
