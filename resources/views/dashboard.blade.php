@extends('layouts.app')

@section('title', 'Личный кабинет')

@section('content')
    @if ($user === null)
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="alert alert-warning">
                    <h1 class="h5">Вы не авторизованы</h1>
                    <p class="mb-3">Чтобы увидеть свои занятия, войдите или зарегистрируйтесь.</p>
                    <a href="{{ route('login') }}" class="btn btn-primary btn-sm">Войти</a>
                    <a href="{{ route('register') }}" class="btn btn-outline-secondary btn-sm">Регистрация</a>
                </div>
            </div>
        </div>
    @else
        <h1 class="h4 mb-4">Личный кабинет</h1>

        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h6 text-secondary text-uppercase mb-3">Данные учётной записи</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-3">Фамилия</dt>
                    <dd class="col-sm-9">{{ $user->lastname }}</dd>

                    <dt class="col-sm-3">Имя</dt>
                    <dd class="col-sm-9">{{ $user->firstname }}{{ $user->patronymic ? ' '.$user->patronymic : '' }}</dd>

                    <dt class="col-sm-3">Электронная почта</dt>
                    <dd class="col-sm-9">{{ $user->email }}</dd>

                    <dt class="col-sm-3">Телефон</dt>
                    <dd class="col-sm-9">{{ $user->phone }}</dd>

                    <dt class="col-sm-3">Роль</dt>
                    <dd class="col-sm-9">
                        @if ($user->user_type === \App\Enums\UserTypes::group_admin)
                            <span class="badge text-bg-primary">Администратор</span>
                        @else
                            <span class="badge text-bg-secondary">Пользователь</span>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h6 text-secondary text-uppercase mb-3">Мои записи на занятия</h2>

                @forelse ($registrations as $registration)
                    @if ($loop->first)
                        <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                            <tr>
                                <th>Занятие</th>
                                <th>Когда</th>
                                <th>Комната</th>
                                <th>Комментарий</th>
                            </tr>
                            </thead>
                            <tbody>
                    @endif
                            <tr>
                                <td>{{ $registration->schedule->lesson->name }}</td>
                                <td>{{ $registration->schedule->start_time->format('d.m.Y H:i') }}</td>
                                <td>{{ $registration->schedule->room_number }}</td>
                                <td class="text-secondary">{{ $registration->comment ?? '—' }}</td>
                            </tr>
                    @if ($loop->last)
                            </tbody>
                        </table>
                        </div>
                    @endif
                @empty
                    <p class="text-secondary mb-0">Записей на занятия пока нет.</p>
                @endforelse
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h6 text-secondary text-uppercase mb-3">Доступные занятия</h2>
                <div class="row">
                    <div class="col-12">
                        {{-- вот сюда впиливаем datatable.js --}}
                    </div>
                </div>


            </div>
        </div>


        @if ($user->user_type === \App\Enums\UserTypes::group_admin)
            <div class="card mb-4">
                <div class="card-body">
                    <h2 class="h6 text-secondary text-uppercase mb-3">Созданные занятия</h2>

                    @forelse ($administeredLessons as $lesson)
                        @if ($loop->first)
                            <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Название</th>
                                    <th>Статус</th>
                                    <th>Проведений</th>
                                </tr>
                                </thead>
                                <tbody>
                        @endif
                                <tr>
                                    <td>{{ $lesson->name }}</td>
                                    <td class="text-secondary">{{ $lesson->status->value }}</td>
                                    <td>{{ $lesson->schedules_count }}</td>
                                </tr>
                        @if ($loop->last)
                                </tbody>
                            </table>
                            </div>
                        @endif
                    @empty
                        <p class="text-secondary mb-0">Занятий пока нет.</p>
                    @endforelse
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body">
                    <h2 class="h6 text-secondary text-uppercase mb-3">Созданные проведения в расписании</h2>

                    @forelse ($createdSchedules as $schedule)
                        @if ($loop->first)
                            <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Занятие</th>
                                    <th>Когда</th>
                                    <th>Комната</th>
                                    <th>Записей / мест</th>
                                </tr>
                                </thead>
                                <tbody>
                        @endif
                                <tr>
                                    <td>{{ $schedule->lesson->name }}</td>
                                    <td>{{ $schedule->start_time->format('d.m.Y H:i') }}</td>
                                    <td>{{ $schedule->room_number }}</td>
                                    <td>{{ $schedule->registrations_count }} / {{ $schedule->max_students }}</td>
                                </tr>
                        @if ($loop->last)
                                </tbody>
                            </table>
                            </div>
                        @endif
                    @empty
                        <p class="text-secondary mb-0">Проведений пока нет.</p>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h2 class="h6 text-secondary text-uppercase mb-3">Записи на мои занятия</h2>

                    @forelse ($lessonRegistrations as $registration)
                        @if ($loop->first)
                            <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Посетитель</th>
                                    <th>Занятие</th>
                                    <th>Когда</th>
                                    <th>Комната</th>
                                </tr>
                                </thead>
                                <tbody>
                        @endif
                                <tr>
                                    <td>{{ $registration->user->lastname }} {{ $registration->user->firstname }}</td>
                                    <td>{{ $registration->schedule->lesson->name }}</td>
                                    <td>{{ $registration->schedule->start_time->format('d.m.Y H:i') }}</td>
                                    <td>{{ $registration->schedule->room_number }}</td>
                                </tr>
                        @if ($loop->last)
                                </tbody>
                            </table>
                            </div>
                        @endif
                    @empty
                        <p class="text-secondary mb-0">На занятия пока никто не записан.</p>
                    @endforelse
                </div>
            </div>
        @endif
    @endif
@endsection
