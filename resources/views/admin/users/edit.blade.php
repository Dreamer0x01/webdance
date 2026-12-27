@extends('layouts.app')

@section('title', 'Редактирование пользователя')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-1">{{ $user->lastname }} {{ $user->firstname }} {{ $user->patronymic }}</h1>
                    <p class="text-secondary">Никнейм: {{ $user->name }}</p>

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('admin.users.update', $user) }}">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="email" class="form-label">Электронная почта</label>
                            <input type="email" class="form-control @error('email') is-invalid @enderror"
                                   id="email" name="email" value="{{ old('email', $user->email) }}" required>
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label">Телефон</label>
                            <input type="tel" class="form-control @error('phone') is-invalid @enderror"
                                   id="phone" name="phone" value="{{ old('phone', $user->phone) }}" required>
                        </div>

                        <div class="form-check mb-4">
                            {{-- Скрытое поле нужно, чтобы снятая галочка тоже уходила на сервер:
                                 браузер не отправляет неотмеченные чекбоксы. --}}
                            <input type="hidden" name="is_admin" value="0">
                            <input class="form-check-input" type="checkbox" value="1"
                                   id="is_admin" name="is_admin"
                                   @checked(old('is_admin', $user->user_type === \App\Enums\UserTypes::group_admin))>
                            <label class="form-check-label" for="is_admin">
                                Назначить администратором
                            </label>
                            <div class="form-text">
                                Администратор управляет занятиями и видит список пользователей.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">Сохранить</button>
                        <a href="{{ route('admin.users.index') }}" class="btn btn-link">Отмена</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
