{{-- Вход по коду из СМС: шаг первый, ввод телефона. --}}
@extends('layouts.app')

@section('title', 'Вход по коду из СМС')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-3">Вход по коду из СМС</h1>

                    <p class="text-secondary">
                        Подойдёт, если вы записывались по ссылке или QR-коду
                        и пароль не задавали.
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

                    <form method="POST" action="{{ route('login.code.store') }}">
                        @csrf

                        <div class="mb-4">
                            <label for="phone" class="form-label">Телефон</label>
                            <input type="tel" class="form-control @error('phone') is-invalid @enderror"
                                   id="phone" name="phone" value="{{ old('phone') }}"
                                   placeholder="+7 901 000-00-01" required autofocus>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Получить код</button>
                    </form>

                    <hr class="my-4">

                    <p class="mb-0 text-secondary">
                        Знаете пароль? <a href="{{ route('login') }}">Войти по паролю</a>
                    </p>
                    <p class="mb-0 text-secondary">
                        Нет учётной записи? <a href="{{ route('register') }}">Зарегистрироваться</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
