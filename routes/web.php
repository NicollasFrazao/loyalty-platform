<?php

declare(strict_types=1);

use App\Http\Controllers\BackOffice\CompanyController;
use App\Http\Controllers\BackOffice\ModuleController;
use App\Http\Controllers\BackOffice\PurchaseController;
use App\Http\Controllers\BackOffice\SessionController;
use App\Http\Controllers\BackOffice\StaffController;
use App\Http\Controllers\BackOffice\StaffRemovalController;
use App\Http\Controllers\BackOffice\StaffRoleController;
use Illuminate\Support\Facades\Route;

// An id in a URL is a positive integer, so the identifiers of the domain accept it.
Route::pattern('company', '[1-9][0-9]{0,18}');
Route::pattern('member', '[1-9][0-9]{0,18}');

Route::view('/', 'welcome')->name('home');

// The back office (L1): staff members sign in once, then pick one of the companies they are
// assigned to. Every route that acts on a company names it in the URL and passes `acting`, which
// answers 404 unless an assignment links the signed-in person to it (ADR 0007).
Route::middleware('guest')->group(static function (): void {
    Route::get('/back-office/login', [SessionController::class, 'create'])->name('login');
    Route::post('/back-office/login', [SessionController::class, 'store']);
});

Route::middleware('auth')->prefix('back-office')->group(static function (): void {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/', [CompanyController::class, 'index'])->name('back-office');

    Route::middleware('acting')->prefix('companies/{company}')->group(static function (): void {
        Route::get('/', [ModuleController::class, 'index'])->name('back-office.company');
        Route::put('/modules/{module}', [ModuleController::class, 'update'])->name('back-office.modules');
        Route::get('/staff', [StaffController::class, 'index'])->name('back-office.staff');
        Route::post('/staff', [StaffController::class, 'store'])->name('back-office.staff.store');
        Route::patch('/staff/{member}', [StaffRoleController::class, 'update'])->name('back-office.staff.update');
        Route::delete('/staff/{member}', [StaffRemovalController::class, 'destroy'])->name('back-office.staff.destroy');

        // The wallet (L4): any staff member records a purchase at the counter and credits its cashback.
        Route::middleware('module:cashback')->group(static function (): void {
            Route::get('/purchases', [PurchaseController::class, 'create'])->name('back-office.purchases');
            Route::post('/purchases', [PurchaseController::class, 'store'])->name('back-office.purchases.store');
        });
    });
});
