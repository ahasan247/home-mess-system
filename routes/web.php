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
    Route::post('/manager/claim', [DashboardController::class, 'claimManager'])
        ->middleware('mess.active')->name('manager.claim');
    Route::post('/manager/handover', [DashboardController::class, 'handoverManager'])
        ->middleware('mess.active')->name('manager.handover');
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

Route::middleware(['mess.auth', 'mess.meal-operator'])->group(function (): void {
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

Route::middleware(['mess.auth', 'mess.meal-operator'])->group(function (): void {
    Route::post('/accounting/recalculate', [\App\Http\Controllers\AccountingController::class, 'recalculate'])
        ->name('accounting.recalculate');
});

Route::middleware(['mess.auth', 'mess.admin'])->group(function (): void {
    Route::post('/accounting/opening-meals', [\App\Http\Controllers\AccountingController::class, 'saveOpeningMeals'])
        ->name('accounting.opening-meals.save');
});


// House details are private: controller enforces member ownership for every GET.
Route::middleware('mess.auth')->group(function (): void {
    Route::get('/house', [\App\Http\Controllers\HouseController::class, 'index'])->name('house.index');
    Route::get('/house/members/{member}', [\App\Http\Controllers\HouseController::class, 'show'])
        ->whereNumber('member')->name('house.show');
});

Route::middleware(['mess.auth', 'mess.active'])->group(function (): void {
    Route::get('/development-fund', [\App\Http\Controllers\HouseController::class, 'fund'])
        ->name('fund.index');
});

Route::middleware(['mess.auth', 'mess.admin'])->group(function (): void {
    Route::get('/house/admin/members/{member}/defaults', [\App\Http\Controllers\HouseController::class, 'defaults'])
        ->whereNumber('member')->name('house.defaults');
    Route::post('/house/admin/members/{member}/defaults', [\App\Http\Controllers\HouseController::class, 'saveDefaults'])
        ->whereNumber('member')->name('house.defaults.save');
    Route::get('/house/admin/members/{member}/bill', [\App\Http\Controllers\HouseController::class, 'billForm'])
        ->whereNumber('member')->name('house.bill.form');
    Route::post('/house/admin/members/{member}/bill', [\App\Http\Controllers\HouseController::class, 'saveBill'])
        ->whereNumber('member')->name('house.bill.save');
    Route::get('/house/admin/members/{member}/payment', [\App\Http\Controllers\HouseController::class, 'paymentForm'])
        ->whereNumber('member')->name('house.payment.form');
    Route::post('/house/admin/members/{member}/payment', [\App\Http\Controllers\HouseController::class, 'savePayment'])
        ->whereNumber('member')->name('house.payment.save');
    Route::post('/house/admin/payments/{payment}/void', [\App\Http\Controllers\HouseController::class, 'voidPayment'])
        ->whereNumber('payment')->name('house.payment.void');
    Route::get('/house/admin/members/{member}/opening', [\App\Http\Controllers\HouseController::class, 'openingForm'])
        ->whereNumber('member')->name('house.opening.form');
    Route::post('/house/admin/members/{member}/opening', [\App\Http\Controllers\HouseController::class, 'saveOpening'])
        ->whereNumber('member')->name('house.opening.save');

    Route::post('/development-fund/opening', [\App\Http\Controllers\HouseController::class, 'saveFundOpening'])
        ->name('fund.opening.save');
    Route::get('/development-fund/expenses/create', [\App\Http\Controllers\HouseController::class, 'expenseForm'])
        ->name('fund.expense.create');
    Route::post('/development-fund/expenses', [\App\Http\Controllers\HouseController::class, 'saveExpense'])
        ->name('fund.expense.save');
    Route::get('/development-fund/expenses/{expense}/edit', [\App\Http\Controllers\HouseController::class, 'expenseForm'])
        ->whereNumber('expense')->name('fund.expense.edit');
    Route::put('/development-fund/expenses/{expense}', [\App\Http\Controllers\HouseController::class, 'saveExpense'])
        ->whereNumber('expense')->name('fund.expense.update');
    Route::post('/development-fund/expenses/{expense}/cancel', [\App\Http\Controllers\HouseController::class, 'cancelExpense'])
        ->whereNumber('expense')->name('fund.expense.cancel');
});


Route::middleware('mess.auth')->group(function (): void {
    Route::get('/reports', [\App\Http\Controllers\AccountingController::class, 'report'])
        ->name('reports.index');
    Route::get('/reports/export/{format}', [\App\Http\Controllers\AccountingController::class, 'exportReport'])
        ->whereIn('format', ['pdf', 'xlsx'])->name('reports.export');
    Route::get('/settlements/{settlement}/receipt.pdf',
        [\App\Http\Controllers\AccountingController::class, 'settlementReceipt'])
        ->whereNumber('settlement')->name('settlement.receipt');
    Route::get('/my-settlement',
        [\App\Http\Controllers\AccountingController::class, 'mySettlement'])
        ->name('settlement.my-receipt');
});

Route::middleware(['mess.auth', 'mess.admin'])->group(function (): void {
    Route::get('/admin/closing', [\App\Http\Controllers\AccountingController::class, 'closing'])
        ->name('closing.index');
    Route::post('/admin/closing/close', [\App\Http\Controllers\AccountingController::class, 'closeMonth'])
        ->name('closing.close');
    Route::post('/admin/closing/reopen', [\App\Http\Controllers\AccountingController::class, 'reopenMonth'])
        ->name('closing.reopen');
    Route::post('/admin/closing/bazar-opening',
        [\App\Http\Controllers\AccountingController::class, 'saveBazarOpening'])
        ->name('closing.bazar-opening');

    Route::get('/admin/settlements', [\App\Http\Controllers\AdminController::class, 'settlements'])
        ->name('admin.settlements.index');
    Route::get('/admin/settlements/member/{member}',
        [\App\Http\Controllers\AdminController::class, 'settlementForm'])
        ->whereNumber('member')->name('admin.settlements.member');
    Route::post('/admin/settlements/member/{member}/prepare',
        [\App\Http\Controllers\AdminController::class, 'prepareSettlement'])
        ->whereNumber('member')->name('admin.settlements.prepare');
    Route::post('/admin/settlements/{settlement}/confirm',
        [\App\Http\Controllers\AdminController::class, 'confirmSettlement'])
        ->whereNumber('settlement')->name('admin.settlements.confirm');
});
