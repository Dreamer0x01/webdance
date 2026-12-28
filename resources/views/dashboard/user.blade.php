@extends('layouts.app')

@section('title', 'Личный кабинет')

@push('scripts')
    <script src="{{ asset('js/schedule-table.js') }}"></script>
@endpush

@section('content')
    <h1 class="h4 mb-4">Личный кабинет</h1>

    @include('dashboard.partials.account')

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
                            <th>Зал</th>
                            <th>Стоимость</th>
                            <th>Оплата</th>
                            <th>Комментарий</th>
                        </tr>
                        </thead>
                        <tbody>
                @endif
                        <tr>
                            <td>
                                <a href="{{ route('schedule.show', $registration->schedule) }}">
                                    {{ $registration->schedule->lesson->name }}
                                </a>
                            </td>
                            <td>{{ $registration->schedule->start_time->format('d.m.Y H:i') }}</td>
                            <td>№{{ $registration->schedule->room->number }}</td>
                            <td>{{ (int) $registration->schedule->price }} ₽</td>
                            <td>
                                @include('dashboard.partials.payment-state', [
                                    'registration' => $registration,
                                    'withAction' => true,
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
                <p class="text-secondary mb-0">Записей на занятия пока нет.</p>
            @endforelse
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h6 text-secondary text-uppercase mb-3">Доступные занятия</h2>
            <div class="row">
                <div class="col-12">
                    <table id="schedule-table"
                           class="table table-sm table-hover align-middle w-100"
                           data-url="{{ route('schedule.data') }}">
                        <thead>
                        <tr>
                            <th>Дата</th>
                            <th>День недели</th>
                            <th>Время</th>
                            <th class="text-center">Зал</th>
                            <th>Занятие</th>
                            <th class="text-end">Запись</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Описание занятия: заголовок и текст подставляет schedule-table.js
         из данных строки, поэтому разметки в ответе сервера нет. --}}
    <div class="modal fade" id="lesson-info-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title h5"></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
                </div>
                <div class="modal-body"></div>
            </div>
        </div>
    </div>
@endsection
