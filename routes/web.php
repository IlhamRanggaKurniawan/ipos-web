<?php

use App\Domain\Master\Http\Controllers\MasterEntityController;
use App\Domain\Master\MasterEntities;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware('auth')->prefix('master')->name('master.')
    ->where(['entity' => implode('|', MasterEntities::slugs())])
    ->group(function () {
        Route::get('{entity}', [MasterEntityController::class, 'index'])->name('crud.index');
        Route::post('{entity}', [MasterEntityController::class, 'store'])->name('crud.store');
        Route::put('{entity}/{id}', [MasterEntityController::class, 'update'])->whereNumber('id')->name('crud.update');
        Route::delete('{entity}/{id}', [MasterEntityController::class, 'destroy'])->whereNumber('id')->name('crud.destroy');
    });

require __DIR__.'/auth.php';
