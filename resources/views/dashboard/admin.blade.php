@extends('layouts.app')

@section('title', 'Кабинет администратора')

@section('content')
    <h1 class="h4 mb-4">Кабинет администратора</h1>

    @include('dashboard.partials.account')

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 text-secondary text-uppercase mb-0">Мои занятия</h2>
                <a href="{{ route('admin.lessons.create') }}" class="btn btn-sm btn-primary">
                    Создать занятие
                </a>
            </div>

            @forelse ($administeredLessons as $lesson)
                @if ($loop->first)
                    <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Название</th>
                            <th>Статус</th>
                            <th class="text-center">Проведений</th>
                            <th class="text-end">Действия</th>
                        </tr>
                        </thead>
                        <tbody>
                @endif
                        <tr>
                            <td>{{ $lesson->name }}</td>
                            <td class="text-secondary">{{ $lesson->status->value }}</td>
                            <td class="text-center">{{ $lesson->schedules_count }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.lessons.edit', $lesson) }}"
                                   class="btn btn-sm btn-outline-primary">Изменить</a>

                                <form method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}"
                                      class="d-inline"
                                      onsubmit="return confirm('Удалить занятие «{{ $lesson->name }}»?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Удалить</button>
                                </form>
                            </td>
                        </tr>
                @if ($loop->last)
                        </tbody>
                    </table>
                    </div>
                @endif
            @empty
                <p class="text-secondary mb-0">Занятий пока нет — создайте первое.</p>
            @endforelse
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 text-secondary text-uppercase mb-0">Расписание моих занятий</h2>
                <a href="{{ route('admin.schedules.create') }}" class="btn btn-sm btn-primary">
                    Добавить проведение
                </a>
            </div>

            @forelse ($createdSchedules as $schedule)
                @if ($loop->first)
                    <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Занятие</th>
                            <th>Когда</th>
                            <th>Зал</th>
                            <th class="text-end">Стоимость</th>
                            <th class="text-center">Записей / мест</th>
                            <th class="text-end">Действия</th>
                        </tr>
                        </thead>
                        <tbody>
                @endif
                        <tr>
                            <td>{{ $schedule->lesson->name }}</td>
                            <td class="text-nowrap">
                                {{ $schedule->start_time->format('d.m.Y H:i') }}–{{ $schedule->end_time->format('H:i') }}
                            </td>
                            <td>№{{ $schedule->room->number }} {{ $schedule->room->name }}</td>
                            <td class="text-end">{{ (int) $schedule->price }} ₽</td>
                            <td class="text-center">
                                {{ $schedule->registrations_count }} / {{ $schedule->max_students }}
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.schedules.qr', $schedule) }}"
                                   class="btn btn-sm btn-outline-secondary">Ссылка и QR</a>

                                <a href="{{ route('admin.schedules.edit', $schedule) }}"
                                   class="btn btn-sm btn-outline-primary">Изменить</a>

                                <form method="POST" action="{{ route('admin.schedules.destroy', $schedule) }}"
                                      class="d-inline"
                                      onsubmit="return confirm('Удалить проведение {{ $schedule->start_time->format('d.m.Y H:i') }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Удалить</button>
                                </form>
                            </td>
                        </tr>
                @if ($loop->last)
                        </tbody>
                    </table>
                    </div>
                @endif
            @empty
                <p class="text-secondary mb-0">В расписании пока пусто.</p>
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
                            <th>Зал</th>
                            <th>Оплата</th>
                            <th>Комментарий</th>
                        </tr>
                        </thead>
                        <tbody>
                @endif
                        <tr>
                            <td>{{ $registration->user->lastname }} {{ $registration->user->firstname }}</td>
                            <td>{{ $registration->schedule->lesson->name }}</td>
                            <td class="text-nowrap">{{ $registration->schedule->start_time->format('d.m.Y H:i') }}</td>
                            <td>№{{ $registration->schedule->room->number }}</td>
                            <td>
                                @include('dashboard.partials.payment-state', [
                                    'registration' => $registration,
                                    'withAction' => false,
                                ])
                            </td>
                            <td class="text-secondary">{{ $registration->comment ?? '—' }}</td>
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
@endsection
