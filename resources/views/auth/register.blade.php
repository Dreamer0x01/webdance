{{-- Основная форма регистрации: один телефон и, по желанию, логин.
     Остальное студии для записи на занятие не нужно — почта выдаётся
     техническая, входить можно по коду из СМС. --}}
@extends('layouts.app')

@section('title', 'Регистрация')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-1">Регистрация</h1>
                    <p class="text-secondary">
                        Достаточно номера телефона — на него придёт код подтверждения.
                    </p>

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('register.store') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="phone" class="form-label">Телефон</label>
                            <input type="tel" class="form-control @error('phone') is-invalid @enderror"
                                   id="phone" name="phone" value="{{ old('phone') }}"
                                   placeholder="+7 901 000-00-01" required autofocus>
                        </div>

                        <div class="mb-4">
                            <label for="name" class="form-label">
                                Логин <span class="text-secondary">— необязательно</span>
                            </label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror"
                                   id="name" name="name" value="{{ old('name') }}">
                            <div class="form-text">Если не указать, логином станет номер телефона.</div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Получить код</button>
                    </form>

                    <hr class="my-4">

                    <p class="mb-0 text-secondary">
                        Хотите сразу указать ФИО, почту и пароль?
                        <a href="{{ route('register.detailed') }}">Подробная анкета</a>
                    </p>
                    <p class="mb-0 text-secondary">
                        Уже зарегистрированы? <a href="{{ route('login') }}">Войти</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
