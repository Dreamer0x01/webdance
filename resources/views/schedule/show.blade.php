@extends('layouts.app')

@section('title', $schedule->lesson->name.' — '.$schedule->start_time->format('d.m.Y H:i'))

@section('content')
    @php
        $isPast = $schedule->start_time->isPast();
        $noSeats = $seatsLeft < 1;
    @endphp

    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-1">{{ $schedule->lesson->name }}</h1>
                    <p class="text-secondary">{{ $schedule->lesson->description }}</p>

                    <dl class="row mb-4">
                        <dt class="col-sm-4">Дата</dt>
                        <dd class="col-sm-8">
                            {{ $schedule->start_time->format('d.m.Y') }}, {{ $weekday }}
                        </dd>

                        <dt class="col-sm-4">Время</dt>
                        <dd class="col-sm-8">
                            {{ $schedule->start_time->format('H:i') }}–{{ $schedule->end_time->format('H:i') }}
                        </dd>

                        <dt class="col-sm-4">Зал</dt>
                        <dd class="col-sm-8">
                            №{{ $schedule->room->number }} — {{ $schedule->room->name }}
                            @if ($schedule->room->description)
                                <div class="text-secondary small">{{ $schedule->room->description }}</div>
                            @endif
                        </dd>

                        <dt class="col-sm-4">Стоимость</dt>
                        <dd class="col-sm-8">{{ (int) $schedule->price }} ₽</dd>

                        <dt class="col-sm-4">Свободных мест</dt>
                        <dd class="col-sm-8">
                            {{ $seatsLeft }} из {{ $schedule->max_students }}
                        </dd>
                    </dl>

                    @if ($registration !== null)
                        <div class="alert alert-info">
                            Вы записаны на это занятие
                            {{ $registration->created_at?->format('d.m.Y') ? '— запись от '.$registration->created_at->format('d.m.Y') : '' }}.
                            @if ($registration->comment)
                                <div class="mt-2 text-secondary">Ваш комментарий: {{ $registration->comment }}</div>
                            @endif
                        </div>

                        @if ($holdingPayment !== null)
                            {{-- Оплаченную запись отменять нельзя, пока оплата не отвязана:
                                 сначала возврат или перепривязка к другому занятию. --}}
                            <div class="alert alert-warning mb-0">
                                <strong>Отмена записи недоступна.</strong>
                                По записи есть оплата —
                                {{ mb_strtolower($holdingPayment->status->label()) }},
                                {{ (int) $holdingPayment->amount }} ₽
                                ({{ $holdingPayment->type->label() }}).
                                Для возврата обратитесь к администратору.
                                <div class="mt-2">
                                    <a href="{{ route('dashboard') }}">Вернуться в кабинет</a>
                                </div>
                            </div>
                        @else
                            <form method="POST" action="{{ route('schedule.unregister', $schedule) }}">
                                @csrf
                                @method('DELETE')

                                <p>Отменить запись на это занятие?</p>

                                <button type="submit" class="btn btn-outline-danger">Да, выписаться</button>
                                <a href="{{ route('dashboard') }}" class="btn btn-link">Оставить запись</a>
                            </form>

                            <p class="mt-3 mb-0 text-secondary small">
                                <a href="{{ route('public.schedule.payment', $schedule->uuid) }}">
                                    Оплатить участие
                                </a>
                            </p>
                        @endif
                    @elseif ($isPast)
                        <div class="alert alert-secondary mb-0">
                            Это занятие уже прошло, запись недоступна.
                            <a href="{{ route('dashboard') }}">Вернуться в кабинет</a>
                        </div>
                    @elseif ($noSeats)
                        <div class="alert alert-warning mb-0">
                            Свободных мест не осталось.
                            <a href="{{ route('dashboard') }}">Вернуться в кабинет</a>
                        </div>
                    @else
                        <form method="POST" action="{{ route('schedule.register', $schedule) }}">
                            @csrf

                            <div class="mb-3">
                                <label for="comment" class="form-label">
                                    Комментарий <span class="text-secondary">— необязательно</span>
                                </label>
                                <textarea class="form-control @error('comment') is-invalid @enderror"
                                          id="comment" name="comment" rows="2"
                                          placeholder="Например: подойду чуть позже">{{ old('comment') }}</textarea>
                                @error('comment')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <button type="submit" class="btn btn-primary">Записаться</button>
                            <a href="{{ route('dashboard') }}" class="btn btn-link">Отмена</a>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
