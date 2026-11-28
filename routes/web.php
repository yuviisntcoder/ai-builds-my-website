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