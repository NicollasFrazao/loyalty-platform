<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\CheckInController;
use App\Http\Controllers\Api\CodeController;
use App\Http\Controllers\Api\FollowingController;
use App\Http\Controllers\Api\LevelController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Middleware\NegotiateJson;
use App\Http\Middleware\PrivateNoStore;
use App\Http\Middleware\RateLimitHeaders;
use Illuminate\Support\Facades\Route;

// The customer app's API (L2), described in docs/api/openapi.json; the `api` prefix comes from
// bootstrap/app.php. A customer reaches only their own account: no route names a customer.
// The limiters `auth` and `customer` are named in AppServiceProvider; RateLimitHeaders goes before
// the throttle so it rewrites the headers of every answer, a 429 included.
Route::pattern('company', '[1-9][0-9]{0,18}');

Route::prefix('v1')->group(static function (): void {
    // Codes cost an SMS: besides the policy's limit per phone, ten requests a minute per address.
    Route::middleware([RateLimitHeaders::class.':auth', 'throttle:auth'])->group(static function (): void {
        Route::post('/auth/codes', [CodeController::class, 'store']);
        Route::post('/auth/tokens', [TokenController::class, 'store']);
    });

    Route::middleware([PrivateNoStore::class, 'auth:sanctum', RateLimitHeaders::class.':customer', 'throttle:customer'])
        ->group(static function (): void {
            Route::delete('/auth/tokens/current', [TokenController::class, 'destroy'])->name('api.auth.tokens.current');
            Route::get('/me', [ProfileController::class, 'show']);
            Route::patch('/me', [ProfileController::class, 'update'])
                ->middleware(NegotiateJson::class.':application/merge-patch+json');
            Route::delete('/me', [AccountController::class, 'destroy']);
            Route::get('/me/followed-companies', [FollowingController::class, 'index']);
            Route::put('/me/followed-companies/{company}', [FollowingController::class, 'update']);
            Route::delete('/me/followed-companies/{company}', [FollowingController::class, 'destroy']);
            Route::post('/me/followed-companies/{company}/check-ins', [CheckInController::class, 'store']);
            Route::get('/me/followed-companies/{company}/level', [LevelController::class, 'show']);
        });
});
