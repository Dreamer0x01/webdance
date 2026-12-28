{{-- Страница с публичными ссылками на проведение и QR-кодом для печати.
     Картинка отдаётся файлом с сервера, поэтому страницу можно переслать
     копипастом или вложить в письмо — код приедет изображением. --}}
@extends('layouts.app')

@section('title', 'QR-код: '.$schedule->lesson->name)

@push('styles')
    <style>
        /* При печати оставляем только карточку с кодом. */
        @media print {
            nav, .js-no-print { display: none !important; }
            body { background: #fff !important; }
            .card { border: 0 !important; }
        }
    </style>
@endpush

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-body text-center">
                    <h1 class="h4 mb-1">{{ $schedule->lesson->name }}</h1>
                    <p class="text-secondary mb-1">
                        {{ $schedule->start_time->format('d.m.Y H:i') }}–{{ $schedule->end_time->format('H:i') }},
                        зал №{{ $schedule->room->number }} ({{ $schedule->room->name }})
                    </p>
                    <p class="text-secondary">{{ (int) $schedule->price }} ₽</p>

                    <img src="{{ $qrUrl }}" alt="QR-код для записи на занятие"
                         class="img-fluid my-3" width="320" height="320">

                    <p class="mb-0 small text-secondary">
                        Наведите камеру телефона, чтобы открыть страницу записи.
                    </p>
                </div>
            </div>

            <div class="card mt-3 js-no-print">
                <div class="card-body">
                    <h2 class="h6 text-secondary text-uppercase mb-3">Ссылки</h2>

                    <div class="mb-3">
                        <label for="signup-url" class="form-label">Запись на занятие</label>
                        <input type="text" class="form-control" id="signup-url"
                               value="{{ $signupUrl }}" readonly onclick="this.select();">
                    </div>

                    <div class="mb-3">
                        <label for="payment-url" class="form-label">Оплата занятия</label>
                        <input type="text" class="form-control" id="payment-url"
                               value="{{ $paymentUrl }}" readonly onclick="this.select();">
                    </div>

                    <p class="small text-secondary">
                        Обе страницы открываются без входа в систему — ссылку можно
                        переслать посетителю или показать QR-код с экрана.
                    </p>

                    <button type="button" class="btn btn-outline-secondary" onclick="window.print();">
                        Распечатать
                    </button>
                    <a href="{{ route('dashboard') }}" class="btn btn-link">Вернуться в кабинет</a>
                </div>
            </div>
        </div>
    </div>
@endsection
