{{-- Публичная страница оплаты занятия: ссылку можно переслать себе
     на другое устройство, вход в систему не требуется. --}}
@extends('layouts.app')

@section('title', 'Оплата занятия: '.$schedule->lesson->name)

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-body">
                    @include('public.partials.lesson-card')

                    <hr class="my-4">

                    <h2 class="h6 text-secondary text-uppercase mb-3">Оплата участия</h2>

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (($payment ?? null)?->isPaid())
                        {{-- Занятие оплачено — предлагать оплату второй раз незачем. --}}
                        <div class="alert alert-success mb-0">
                            <strong>Занятие оплачено.</strong>
                            {{ (int) $payment->amount }} ₽, {{ mb_strtolower($payment->type->label()) }}
                            @if ($payment->paid_at)
                                , {{ $payment->paid_at->format('d.m.Y H:i') }}
                            @endif
                            <div class="mt-2">
                                <a href="{{ route('dashboard') }}">Мои занятия</a>
                            </div>
                        </div>
                    @else
                        @if (($registration ?? null) === null && auth()->check())
                            {{-- Записи ещё нет, но оплата её создаст — отдельный шаг
                                 записи вошедшему посетителю ни к чему. --}}
                            <p class="text-secondary">
                                Оплата включает запись на занятие: отдельно записываться не нужно.
                            </p>
                        @endif

                    <form method="POST" action="{{ route('public.schedule.pay', $schedule) }}">
                        @csrf

                        @guest
                            <div class="mb-3">
                                <label for="login" class="form-label">Телефон или логин</label>
                                <input type="text" class="form-control @error('login') is-invalid @enderror"
                                       id="login" name="login" value="{{ old('login') }}"
                                       placeholder="+7 901 000-00-01" required>
                                <div class="form-text">Тот, на который сделана запись.</div>
                            </div>
                        @endguest

                        <button type="submit" class="btn btn-success w-100">
                            {{ (($payment ?? null) ? 'Продолжить оплату ' : 'Оплатить ').(int) $schedule->price }} ₽
                        </button>
                    </form>

                    @if (($payment ?? null) && ! $payment->isPaid())
                        <p class="text-secondary small mt-2 mb-0">
                            Оплата уже начата ({{ mb_strtolower($payment->status->label()) }}),
                            кнопка вернёт вас на ту же страницу кассы.
                        </p>
                    @endif
                    @endif

                    <p class="text-secondary small mt-3 mb-0">
                        Ссылку на эту страницу можно переслать себе на другое устройство —
                        вход в систему для оплаты не нужен.
                    </p>
                </div>
            </div>

            <p class="text-secondary small mt-3 mb-0">
                Ещё не записаны?
                <a href="{{ route('public.schedule.show', $schedule) }}">Вернуться к записи</a>
            </p>
        </div>
    </div>
@endsection
