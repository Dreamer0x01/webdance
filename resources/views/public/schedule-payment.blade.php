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

                    <form method="POST" action="{{ route('public.schedule.pay', $schedule) }}">
                        @csrf
                        <button type="submit" class="btn btn-success w-100">
                            Оплатить {{ (int) $schedule->price }} ₽
                        </button>
                    </form>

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
