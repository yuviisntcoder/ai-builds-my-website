<?php

use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ProjectController::class, 'create'])->name('projects.create');
Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
Route::get('/p/{token}', [ProjectController::class, 'show'])->name('projects.show');
Route::post('/p/{token}/gather', [ProjectController::class, 'gather'])->name('projects.gather');
Route::post('/p/{token}/choose', [ProjectController::class, 'choose'])->name('projects.choose');
Route::post('/p/{token}/paste', [ProjectController::class, 'paste'])->name('projects.paste');
Route::post('/p/{token}/review', [ProjectController::class, 'review'])->name('projects.review');
Route::post('/p/{token}/generate', [ProjectController::class, 'generate'])->name('projects.generate');
Route::get('/p/{token}/preview', [ProjectController::class, 'preview'])->name('projects.preview');
Route::post('/p/{token}/publish', [ProjectController::class, 'publish'])->name('projects.publish');
Route::post('/p/{token}/unpublish', [ProjectController::class, 'unpublish'])->name('projects.unpublish');
Route::get('/s/{slug}', [ProjectController::class, 'site'])->name('site.public');
Route::post('/p/{token}/sections/{key}', [ProjectController::class, 'updateSection'])->name('projects.section.update');
Route::post('/p/{token}/sections/{key}/regenerate', [ProjectController::class, 'regenerateSection'])->name('projects.section.regenerate');