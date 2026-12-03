<?php

use Illuminate\Support\Facades\Route;
use Modules\Access\Http\Controllers\RoleAndPermissionController;

/*
 * Parity port of legacy Rest/Routes.php lines 350-362 (roles and permissions),
 * served under /api/v1 inside the legacy admin group
 * (auth:sanctum + throttle:admin + lang, legacy line 137).
 * The module provider adds the /api prefix.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ============================= role and permission ========================/
    Route::get('/roles', [RoleAndPermissionController::class, 'getAllRoles']);
    Route::get('/roles/{id}', [RoleAndPermissionController::class, 'showRole']);
    Route::post('/roles', [RoleAndPermissionController::class, 'addRole']);
    Route::put('/roles/{id}', [RoleAndPermissionController::class, 'updateRole']);
    Route::delete('/roles/{id}', [RoleAndPermissionController::class, 'destroyRole']);
    Route::patch('/users/{userId}/assign-role', [RoleAndPermissionController::class, 'assignRole']);
    Route::patch('/users/{userId}/remove-role', [RoleAndPermissionController::class, 'removeRoleFromUser']);
    // =============================  permission ========================/
    Route::get('/permissions', [RoleAndPermissionController::class, 'getAllPermissions']);
    Route::post('/roles/{roleId}/permissions', [RoleAndPermissionController::class, 'assignPermissionToRole']);
    Route::post('/users/{userId}/permissions', [RoleAndPermissionController::class, 'givePermission']);
    Route::put('/users/{userId}/permissions', [RoleAndPermissionController::class, 'syncPermissions']);
    Route::delete('/users/{userId}/permissions', [RoleAndPermissionController::class, 'removePermission']);
});
