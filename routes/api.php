<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\ModuleController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:login')->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    });

    Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:5,1')
        ->name('auth.password.forgot');
    Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('auth.password.reset');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [AuthController::class, 'changePassword'])->name('auth.password.change');

        Route::get('tokens', [TokenController::class, 'index'])->name('tokens.index');
        Route::post('tokens', [TokenController::class, 'store'])->name('tokens.store');
        Route::delete('tokens/{tokenId}', [TokenController::class, 'destroy'])->whereNumber('tokenId')->name('tokens.destroy');
        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions/{sessionKey}', [SessionController::class, 'destroy'])->name('sessions.destroy');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('notifications/{notificationId}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('settings', [SettingController::class, 'store'])->name('settings.store');
        Route::put('settings/{settingKey}', [SettingController::class, 'update'])
            ->where('settingKey', '[a-z][a-z0-9._-]{0,159}')
            ->name('settings.update');

        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

        Route::get('users/{user}/login-history', [UserController::class, 'loginHistory'])->name('users.login-history');
        Route::put('users/{user}/access', [UserController::class, 'assignAccess'])->name('users.access.update');
        Route::post('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::apiResource('users', UserController::class)->except('destroy');

        Route::patch('permissions/{permission}/deactivate', [PermissionController::class, 'deactivate'])
            ->name('permissions.deactivate');
        Route::patch('modules/{module}/deactivate', [ModuleController::class, 'deactivate'])->name('modules.deactivate');
        Route::post('roles/{role}/clone', [RoleController::class, 'clone'])->name('roles.clone');
        Route::post('roles/{role}/users', [RoleController::class, 'assignUsers'])->name('roles.users.assign');
        Route::delete('roles/{role}/users', [RoleController::class, 'removeUsers'])->name('roles.users.remove');
        Route::apiResource('roles', RoleController::class);
        Route::apiResource('modules', ModuleController::class)->except('destroy');
        Route::apiResource('permissions', PermissionController::class)->except('destroy');
    });
});
