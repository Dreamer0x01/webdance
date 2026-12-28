{{-- Сведения о проведении занятия: общие для публичных страниц записи и оплаты. --}}
<h1 class="h4 mb-1">{{ $schedule->lesson->name }}</h1>
<p class="text-secondary">{{ $schedule->lesson->description }}</p>

<dl class="row mb-0">
    <dt class="col-sm-4">Дата и время</dt>
    <dd class="col-sm-8">
        {{ $schedule->start_time->format('d.m.Y') }},
        {{ $schedule->start_time->format('H:i') }}–{{ $schedule->end_time->format('H:i') }}
    </dd>

    <dt class="col-sm-4">Зал</dt>
    <dd class="col-sm-8">
        №{{ $schedule->room->number }} — {{ $schedule->room->name }}
    </dd>

    <dt class="col-sm-4">Стоимость</dt>
    <dd class="col-sm-8"><strong>{{ (int) $schedule->price }} ₽</strong></dd>

    <dt class="col-sm-4">Свободных мест</dt>
    <dd class="col-sm-8">{{ $seatsLeft }} из {{ $schedule->max_students }}</dd>
</dl>
