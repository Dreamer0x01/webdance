@extends('layouts.app')

@section('title', 'Подробная анкета')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-1">Подробная анкета</h1>
                    <p class="text-secondary">Заполняется целиком — ничего не пропустить.</p>

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('register.detailed.store') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="lastname" class="form-label">Фамилия</label>
                            <input type="text" class="form-control @error('lastname') is-invalid @enderror"
                                   id="lastname" name="lastname" value="{{ old('lastname') }}" required>
                        </div>

                        <div class="mb-3">
                            <label for="firstname" class="form-label">Имя</label>
                            <input type="text" class="form-control @error('firstname') is-invalid @enderror"
                                   id="firstname" name="firstname" value="{{ old('firstname') }}" required>
                        </div>

                        <div class="mb-3">
                            <label for="patronymic" class="form-label">Отчество <span class="text-secondary">— если есть</span></label>
                            <input type="text" class="form-control @error('patronymic') is-invalid @enderror"
                                   id="patronymic" name="patronymic" value="{{ old('patronymic') }}">
                        </div>

                        <div class="mb-3">
                            <label for="name" class="form-label">Никнейм</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror"
                                   id="name" name="name" value="{{ old('name') }}" required>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Электронная почта</label>
                            <input type="email" class="form-control @error('email') is-invalid @enderror"
                                   id="email" name="email" value="{{ old('email') }}" required>
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label">Телефон</label>
                            <input type="tel" class="form-control @error('phone') is-invalid @enderror"
                                   id="phone" name="phone" value="{{ old('phone') }}"
                                   placeholder="+7 901 000-00-01" required>
                            <div class="form-text">На этот номер придёт код подтверждения.</div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Пароль</label>
                            <input type="password" class="form-control @error('password') is-invalid @enderror"
                                   id="password" name="password" required>
                            <div class="form-text">Не короче восьми символов.</div>
                        </div>

                        <div class="mb-4">
                            <label for="password_confirmation" class="form-label">Пароль ещё раз</label>
                            <input type="password" class="form-control"
                                   id="password_confirmation" name="password_confirmation" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Получить код подтверждения</button>
                    </form>

                    <hr class="my-4">

                    <p class="mb-0 text-secondary">
                        Долго? <a href="{{ route('register') }}">Хватит одного телефона</a>
                    </p>
                    <p class="mb-0 text-secondary">
                        Уже зарегистрированы? <a href="{{ route('login') }}">Войти</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
