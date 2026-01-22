<?php

use App\Http\Controllers\Api\AIController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\SchemaColumnController;
use App\Http\Controllers\Api\SchemaRelationshipController;
use App\Http\Controllers\Api\SchemaTableController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Database Schema Designer API Routes
|
*/

// Public routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    // Auth
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', [AuthController::class, 'user']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::put('/password', [AuthController::class, 'changePassword']);
    });

    // Projects
    Route::apiResource('projects', ProjectController::class);
    Route::post('/projects/{project}/duplicate', [ProjectController::class, 'duplicate']);

    // Tables
    Route::post('/tables', [SchemaTableController::class, 'store']);
    Route::get('/tables/{table}', [SchemaTableController::class, 'show']);
    Route::put('/tables/{table}', [SchemaTableController::class, 'update']);
    Route::delete('/tables/{table}', [SchemaTableController::class, 'destroy']);
    Route::post('/tables/positions', [SchemaTableController::class, 'updatePositions']);

    // Columns
    Route::post('/columns', [SchemaColumnController::class, 'store']);
    Route::post('/columns/batch', [SchemaColumnController::class, 'storeBatch']);
    Route::put('/columns/{column}', [SchemaColumnController::class, 'update']);
    Route::delete('/columns/{column}', [SchemaColumnController::class, 'destroy']);
    Route::post('/columns/reorder', [SchemaColumnController::class, 'reorder']);

    // Relationships
    Route::post('/relationships', [SchemaRelationshipController::class, 'store']);
    Route::put('/relationships/{relationship}', [SchemaRelationshipController::class, 'update']);
    Route::delete('/relationships/{relationship}', [SchemaRelationshipController::class, 'destroy']);
    Route::get('/projects/{project}/relationships', [SchemaRelationshipController::class, 'byProject']);

    // Import
    Route::prefix('import')->group(function () {
        Route::post('/sql', [ImportController::class, 'importSql']);
        Route::post('/sql/parse', [ImportController::class, 'parseSql']);
        Route::post('/csv', [ImportController::class, 'importCsv']);
        Route::post('/csv/parse', [ImportController::class, 'parseCsv']);
        Route::post('/json', [ImportController::class, 'importJson']);
    });

    // Export
    Route::prefix('export')->group(function () {
        Route::get('/projects/{project}/sql', [ExportController::class, 'exportSql']);
        Route::get('/projects/{project}/sql/preview', [ExportController::class, 'previewSql']);
        Route::get('/projects/{project}/json', [ExportController::class, 'exportJson']);
        Route::get('/projects/{project}/csv', [ExportController::class, 'exportCsv']);
        Route::get('/projects/{project}/laravel', [ExportController::class, 'exportLaravelMigration']);
        Route::get('/projects/{project}/laravel/preview', [ExportController::class, 'previewLaravelMigration']);
    });

    // AI Features
    Route::prefix('ai')->group(function () {
        Route::get('/projects/{project}/detect-relationships', [AIController::class, 'detectRelationships']);
        Route::post('/projects/{project}/apply-relationships', [AIController::class, 'applyRelationships']);
        Route::post('/infer-types', [AIController::class, 'inferDataTypes']);
        Route::get('/tables/{table}/suggest-indexes', [AIController::class, 'suggestIndexes']);
        Route::get('/projects/{project}/suggest-normalization', [AIController::class, 'suggestNormalization']);
        Route::post('/generate-from-description', [AIController::class, 'generateFromDescription']);
    });
});
