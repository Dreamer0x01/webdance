<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

/*
 * Регистрация: анкета, затем подтверждение кодом из СМС.
 * После верного кода пользователь создаётся и сразу получает токены.
 */
Route::get('/register', [RegisterController::class, 'create'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
Route::get('/register/verify', [RegisterController::class, 'showVerify'])->name('register.verify');
Route::post('/register/verify', [RegisterController::class, 'verify'])->name('register.verify.store');

/*
 * Вход и выход.
 */
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

/*
 * Личный кабинет открыт и гостю: страница сама сообщает, что он не авторизован.
 */
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

/*
 * Раздел администратора.
 */
Route::middleware('group.admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
});
