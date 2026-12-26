<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:20,1')
    ->name('login.attempt');

Route::middleware('mess.auth')->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['mess.auth', 'mess.admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/members', [\App\Http\Controllers\AdminController::class, 'members'])->name('members.index');
    Route::get('/members/create', [\App\Http\Controllers\AdminController::class, 'createMember'])->name('members.create');
    Route::post('/members', [\App\Http\Controllers\AdminController::class, 'storeMember'])->name('members.store');
    Route::get('/members/{member}/edit', [\App\Http\Controllers\AdminController::class, 'editMember'])
        ->whereNumber('member')->name('members.edit');
    Route::put('/members/{member}', [\App\Http\Controllers\AdminController::class, 'updateMember'])
        ->whereNumber('member')->name('members.update');

    Route::get('/menus', [\App\Http\Controllers\AdminController::class, 'menus'])->name('menus.index');
    Route::post('/menus', [\App\Http\Controllers\AdminController::class, 'storeMenu'])->name('menus.store');
    Route::get('/menus/{menu}/edit', [\App\Http\Controllers\AdminController::class, 'editMenu'])
        ->whereNumber('menu')->name('menus.edit');
    Route::put('/menus/{menu}', [\App\Http\Controllers\AdminController::class, 'updateMenu'])
        ->whereNumber('menu')->name('menus.update');
});

Route::middleware('mess.auth')->group(function (): void {
    Route::get('/meals', [\App\Http\Controllers\MealController::class, 'index'])->name('meals.index');
});

Route::middleware(['mess.auth', 'mess.active'])->group(function (): void {
    Route::post('/meals/menu', [\App\Http\Controllers\MealController::class, 'saveMenu'])
        ->name('meals.menu.save');
    Route::post('/meals/attendance', [\App\Http\Controllers\MealController::class, 'saveAttendance'])
        ->name('meals.attendance.save');
});


Route::middleware('mess.auth')->group(function (): void {
    Route::get('/bazar', [\App\Http\Controllers\BazarController::class, 'index'])->name('bazar.index');
    Route::get('/deposits', [\App\Http\Controllers\BazarController::class, 'deposits'])->name('deposits.index');
});

Route::middleware(['mess.auth', 'mess.active'])->group(function (): void {
    Route::get('/bazar/create', [\App\Http\Controllers\BazarController::class, 'create'])->name('bazar.create');
    Route::post('/bazar', [\App\Http\Controllers\BazarController::class, 'store'])->name('bazar.store');
    Route::get('/bazar/{bazar}/edit', [\App\Http\Controllers\BazarController::class, 'edit'])
        ->whereNumber('bazar')->name('bazar.edit');
    Route::put('/bazar/{bazar}', [\App\Http\Controllers\BazarController::class, 'update'])
        ->whereNumber('bazar')->name('bazar.update');
});

Route::middleware(['mess.auth', 'mess.admin'])->group(function (): void {
    Route::post('/bazar/{bazar}/cancel', [\App\Http\Controllers\BazarController::class, 'cancel'])
        ->whereNumber('bazar')->name('bazar.cancel');

    Route::get('/deposits/create', [\App\Http\Controllers\BazarController::class, 'createDeposit'])->name('deposits.create');
    Route::post('/deposits', [\App\Http\Controllers\BazarController::class, 'storeDeposit'])->name('deposits.store');
    Route::get('/deposits/{deposit}/edit', [\App\Http\Controllers\BazarController::class, 'editDeposit'])
        ->whereNumber('deposit')->name('deposits.edit');
    Route::put('/deposits/{deposit}', [\App\Http\Controllers\BazarController::class, 'updateDeposit'])
        ->whereNumber('deposit')->name('deposits.update');
    Route::post('/deposits/{deposit}/cancel', [\App\Http\Controllers\BazarController::class, 'cancelDeposit'])
        ->whereNumber('deposit')->name('deposits.cancel');
});


Route::middleware('mess.auth')->group(function (): void {
    Route::get('/accounting', [\App\Http\Controllers\AccountingController::class, 'index'])
        ->name('accounting.index');
});

Route::middleware(['mess.auth', 'mess.admin'])->group(function (): void {
    Route::post('/accounting/recalculate', [\App\Http\Controllers\AccountingController::class, 'recalculate'])
        ->name('accounting.recalculate');
    Route::post('/accounting/opening-meals', [\App\Http\Controllers\AccountingController::class, 'saveOpeningMeals'])
        ->name('accounting.opening-meals.save');
});
