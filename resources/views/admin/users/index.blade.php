@extends('layouts.app')

@section('title', 'Пользователи')

@section('content')
    <h1 class="h4 mb-4">Пользователи</h1>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Фамилия и имя</th>
                    <th>Никнейм</th>
                    <th>Электронная почта</th>
                    <th>Телефон</th>
                    <th>Роль</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($users as $item)
                    <tr>
                        <td class="text-secondary">{{ $item->id }}</td>
                        <td>
                            {{ $item->lastname }} {{ $item->firstname }}
                            @if ($item->patronymic)
                                {{ $item->patronymic }}
                            @endif
                        </td>
                        <td>{{ $item->name }}</td>
                        <td>{{ $item->email }}</td>
                        <td>{{ $item->phone }}</td>
                        <td>
                            @if ($item->user_type === \App\Enums\UserTypes::group_admin)
                                <span class="badge text-bg-primary">Администратор</span>
                            @else
                                <span class="badge text-bg-secondary">Пользователь</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.users.edit', $item) }}"
                               class="btn btn-sm btn-outline-primary">Редактировать</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $users->links() }}
    </div>
@endsection
