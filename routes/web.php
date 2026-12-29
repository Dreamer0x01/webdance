<?php

use App\Http\Controllers\Admin\LessonController;
use App\Http\Controllers\Admin\LessonScheduleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SmsLoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Payments\YooKassaWebhookController;
use App\Http\Controllers\PublicScheduleController;
use App\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

/*
 * Регистрация: анкета, затем подтверждение кодом из СМС.
 * После верного кода пользователь создаётся и сразу получает токены.
 */
Route::get('/register', [RegisterController::class, 'create'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
Route::get('/register/detailed', [RegisterController::class, 'createDetailed'])->name('register.detailed');
Route::post('/register/detailed', [RegisterController::class, 'storeDetailed'])->name('register.detailed.store');
Route::get('/register/verify', [RegisterController::class, 'showVerify'])->name('register.verify');
Route::post('/register/verify', [RegisterController::class, 'verify'])->name('register.verify.store');

/*
 * Вход и выход.
 */
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

/*
 * Вход по коду из СМС: для тех, кто записался по ссылке из QR-кода и пароля
 * не знает — учётную запись им завели автоматически.
 */
Route::get('/login/code', [SmsLoginController::class, 'create'])->name('login.code');
Route::post('/login/code', [SmsLoginController::class, 'store'])->name('login.code.store');
Route::get('/login/code/verify', [SmsLoginController::class, 'showVerify'])->name('login.code.verify');
Route::post('/login/code/verify', [SmsLoginController::class, 'verify'])->name('login.code.verify.store');

/*
 * Личный кабинет открыт и гостю: страница сама сообщает, что он не авторизован.
 */
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

/*
 * Уведомления платёжной системы об изменении статуса платежа.
 *
 * Запрос приходит от кассы, а не от браузера, поэтому маршрут выведен
 * из проверки CSRF в bootstrap/app.php. Подлинность отправителя проверяется
 * по IP-адресу внутри контроллера.
 */
Route::post('/payments/yookassa/notify', YooKassaWebhookController::class)
    ->name('payments.yookassa.notify');

/*
 * Публичные страницы проведения: открываются по метке из QR-кода, без входа
 * в систему. Короткий префикс /s/ — чтобы ссылка в QR-коде была компактной.
 */
Route::prefix('s')->name('public.schedule.')->group(function () {
    Route::get('/{schedule:uuid}', [PublicScheduleController::class, 'show'])->name('show');
    Route::post('/{schedule:uuid}', [PublicScheduleController::class, 'register'])->name('register');
    Route::delete('/{schedule:uuid}', [PublicScheduleController::class, 'cancel'])->name('cancel');
    Route::get('/{schedule:uuid}/pay', [PublicScheduleController::class, 'payment'])->name('payment');
    Route::post('/{schedule:uuid}/pay', [PublicScheduleController::class, 'pay'])->name('pay');
});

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
    Route::get('schedules/{schedule}/qr', [LessonScheduleController::class, 'qr'])->name('schedules.qr');
    Route::resource('schedules', LessonScheduleController::class)->except(['index', 'show']);
});
