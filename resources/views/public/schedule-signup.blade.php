{{-- Публичная страница записи на занятие: открывается по ссылке из QR-кода,
     вход в систему не требуется. --}}
@extends('layouts.app')

@section('title', 'Запись на занятие: '.$schedule->lesson->name)

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-body">
                    @include('public.partials.lesson-card')

                    <hr class="my-4">

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (($registration ?? null) !== null)
                        {{-- Запись уже есть: отсюда её можно отменить или перейти
                             к оплате. Сама оплата — на соседней странице. --}}
                        <h2 class="h6 text-secondary text-uppercase mb-3">Ваша запись</h2>

                        <div class="alert {{ ($payment ?? null)?->isPaid() ? 'alert-success' : 'alert-info' }}">
                            Вы записаны на это занятие.
                            @if (($payment ?? null)?->isPaid())
                                Участие оплачено: {{ (int) $payment->amount }} ₽,
                                {{ mb_strtolower($payment->type->label()) }}.
                            @else
                                Участие пока не оплачено.
                            @endif
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            @unless (($payment ?? null)?->isPaid())
                                <a href="{{ route('public.schedule.payment', $schedule->uuid) }}"
                                   class="btn btn-success">
                                    Перейти к оплате — {{ (int) $schedule->price }} ₽
                                </a>
                            @endunless

                            @if (($holdingPayment ?? null) === null)
                                <form method="POST"
                                      action="{{ route('public.schedule.cancel', $schedule->uuid) }}"
                                      onsubmit="return confirm('Отменить запись на это занятие?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger">Отменить запись</button>
                                </form>
                            @endif
                        </div>

                        @if (($holdingPayment ?? null) !== null)
                            <p class="text-secondary small mt-3 mb-0">
                                Отменить запись нельзя, пока по ней есть оплата.
                                Для возврата обратитесь к администратору.
                            </p>
                        @endif
                    @elseif ($blocker !== null)
                        <div class="alert alert-secondary mb-0">{{ $blocker }}</div>
                    @else
                        <h2 class="h6 text-secondary text-uppercase mb-3">Записаться на занятие</h2>

                        <form method="POST" action="{{ route('public.schedule.register', $schedule) }}">
                            @csrf

                            @guest
                            <div class="mb-3">
                                <label for="login" class="form-label">Телефон или логин</label>
                                <input type="text" class="form-control @error('login') is-invalid @enderror"
                                       id="login" name="login" value="{{ old('login') }}"
                                       placeholder="+7 901 000-00-01" required autofocus>
                                <div class="form-text">
                                    Если вы у нас впервые, укажите телефон — учётную запись заведём сами.
                                </div>
                            </div>
                            @endguest

                            @guest
                            <div class="mb-3">
                                <label for="nickname" class="form-label">
                                    Логин <span class="text-secondary">— если хотите свой</span>
                                </label>
                                <input type="text" class="form-control @error('nickname') is-invalid @enderror"
                                       id="nickname" name="nickname" value="{{ old('nickname') }}">
                                <div class="form-text">По умолчанию логином станет номер телефона.</div>
                            </div>
                            @endguest

                            <div class="mb-4">
                                <label for="comment" class="form-label">
                                    Комментарий <span class="text-secondary">— необязательно</span>
                                </label>
                                <textarea class="form-control @error('comment') is-invalid @enderror"
                                          id="comment" name="comment" rows="2">{{ old('comment') }}</textarea>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">
                                Записаться на {{ $schedule->start_time->format('d.m.Y H:i') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @if (($registration ?? null) === null)
                {{-- Записанному дублировать нечего: кнопки уже в карточке выше. --}}
                <p class="text-secondary small mt-3 mb-0">
                    Уже записаны и хотите оплатить?
                    <a href="{{ route('public.schedule.payment', $schedule->uuid) }}">Перейти к оплате</a>
                </p>
            @endif
        </div>
    </div>
@endsection
