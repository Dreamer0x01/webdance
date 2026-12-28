{{-- Состояние оплаты записи: бейдж со статусом, а для неоплаченных — ссылка
     на публичную страницу оплаты. Ожидает переменные $registration
     и $withAction (показывать ли ссылку «Оплатить»). --}}
@php
    $payment = $registration->displayedPayment();
    $withAction ??= false;
@endphp

@if ($payment !== null)
    <span class="badge {{ $payment->status->badge() }}">{{ $payment->status->label() }}</span>
    <div class="small text-secondary">
        {{ (int) $payment->amount }} ₽, {{ $payment->type->label() }}
        @if ($payment->paid_at)
            <br>{{ $payment->paid_at->format('d.m.Y H:i') }}
        @endif
    </div>

    @if ($withAction && ! $payment->isPaid())
        <a href="{{ route('public.schedule.payment', $registration->schedule->uuid) }}"
           class="btn btn-sm btn-success mt-1">Оплатить</a>
    @endif
@else
    <span class="badge text-bg-light text-secondary">Не оплачено</span>

    @if ($withAction)
        <div class="mt-1">
            <a href="{{ route('public.schedule.payment', $registration->schedule->uuid) }}"
               class="btn btn-sm btn-success">
                Оплатить {{ (int) $registration->schedule->price }} ₽
            </a>
        </div>
    @endif
@endif
