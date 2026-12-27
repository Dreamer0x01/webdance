<div class="card mb-4">
    <div class="card-body">
        <h2 class="h6 text-secondary text-uppercase mb-3">Данные учётной записи</h2>
        <dl class="row mb-0">
            <dt class="col-sm-3">Фамилия</dt>
            <dd class="col-sm-9">{{ $user->lastname }}</dd>

            <dt class="col-sm-3">Имя</dt>
            <dd class="col-sm-9">{{ $user->firstname }}{{ $user->patronymic ? ' '.$user->patronymic : '' }}</dd>

            <dt class="col-sm-3">Электронная почта</dt>
            <dd class="col-sm-9">{{ $user->email }}</dd>

            <dt class="col-sm-3">Телефон</dt>
            <dd class="col-sm-9">{{ $user->phone }}</dd>

            <dt class="col-sm-3">Роль</dt>
            <dd class="col-sm-9">
                @if ($user->user_type === \App\Enums\UserTypes::group_admin)
                    <span class="badge text-bg-primary">Администратор</span>
                @else
                    <span class="badge text-bg-secondary">Пользователь</span>
                @endif
            </dd>
        </dl>
    </div>
</div>
