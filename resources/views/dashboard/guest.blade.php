@extends('layouts.app')

@section('title', 'Личный кабинет')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="alert alert-warning">
                <h1 class="h5">Вы не авторизованы</h1>
                <p class="mb-3">Чтобы увидеть свои занятия, войдите или зарегистрируйтесь.</p>
                <a href="{{ route('login') }}" class="btn btn-primary btn-sm">Войти</a>
                <a href="{{ route('register') }}" class="btn btn-outline-secondary btn-sm">Регистрация</a>
            </div>
        </div>
    </div>
@endsection
