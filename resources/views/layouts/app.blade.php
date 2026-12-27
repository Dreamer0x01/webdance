<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Webdance')</title>
    {{-- Bootstrap подключён с CDN намеренно: ставить его в сборку Vite ради
         нескольких форм незачем, а JavaScript здесь не используется вовсе. --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand bg-white border-bottom mb-4">
    <div class="container">
        <a class="navbar-brand" href="{{ route('dashboard') }}">Webdance</a>
        <ul class="navbar-nav me-auto">
            <li class="nav-item">
                <a class="nav-link" href="{{ route('dashboard') }}">Личный кабинет</a>
            </li>
            @if (auth()->check() && auth()->user()->user_type === \App\Enums\UserTypes::group_admin)
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('admin.users.index') }}">Пользователи</a>
                </li>
            @endif
        </ul>
        <ul class="navbar-nav">
            @if (auth()->check())
                <li class="nav-item d-flex align-items-center me-3 text-secondary">
                    {{ auth()->user()->name }}
                </li>
                <li class="nav-item">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Выйти</button>
                    </form>
                </li>
            @else
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('login') }}">Вход</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('register') }}">Регистрация</a>
                </li>
            @endif
        </ul>
    </div>
</nav>

<main class="container pb-5">
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if (session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>
