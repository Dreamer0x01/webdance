<?php

use App\Http\Controllers\Admin\LessonController;
use App\Http\Controllers\Admin\LessonScheduleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ScheduleController;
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
 * Расписание и запись на занятия — только для своих.
 *
 * Данные таблицы отдаются отдельным запросом: JwtAuthenticate уже опознал
 * пользователя, поэтому флаг «записан ли» считается прямо в выдаче.
 */
Route::middleware('auth')->group(function () {
    Route::get('/schedule/data', [ScheduleController::class, 'data'])->name('schedule.data');
    Route::get('/schedule/{schedule}', [ScheduleController::class, 'show'])->name('schedule.show');
    Route::post('/schedule/{schedule}/register', [ScheduleController::class, 'register'])->name('schedule.register');
    Route::delete('/schedule/{schedule}/register', [ScheduleController::class, 'unregister'])->name('schedule.unregister');
});

/*
 * Раздел администратора.
 */
Route::middleware('group.admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');

    // Занятия и их проведения в расписании: списки показывает личный кабинет,
    // поэтому отдельные index и show здесь не нужны.
    Route::resource('lessons', LessonController::class)->except(['index', 'show']);
    Route::resource('schedules', LessonScheduleController::class)->except(['index', 'show']);
});
