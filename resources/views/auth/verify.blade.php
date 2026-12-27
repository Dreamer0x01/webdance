@extends('layouts.app')

@section('title', 'Подтверждение телефона')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-3">Подтверждение телефона</h1>

                    <p class="text-secondary">
                        Код отправлен на номер <strong>{{ $phone }}</strong>.
                        После подтверждения вход выполнится автоматически.
                    </p>

                    <div class="alert alert-info">
                        Отправка СМС пока заглушена: введите код
                        <strong>{{ \App\Services\Sms\StubSmsCodeProvider::STUB_CODE }}</strong>.
                    </div>

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('register.verify.store') }}">
                        @csrf

                        <div class="mb-4">
                            <label for="code" class="form-label">Код из СМС</label>
                            <input type="text" inputmode="numeric" autocomplete="one-time-code"
                                   class="form-control @error('code') is-invalid @enderror"
                                   id="code" name="code" required autofocus>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Подтвердить и войти</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
