<?php

namespace App\Models;

use App\Enums\PaymentStatuses;
use Database\Factories\LessonRegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('lesson_users_registrations')]
#[Fillable(['scheduled_lesson_id', 'user_id', 'comment'])]
class LessonRegistration extends Model
{
    /** @use HasFactory<LessonRegistrationFactory> */
    use HasFactory;

    /** В таблице нет updated_at — Eloquent заполняет только created_at. */
    const UPDATED_AT = null;

    /**
     * Проведение занятия, на которое сделана запись.
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(LessonSchedule::class, 'scheduled_lesson_id');
    }

    /**
     * Записавшийся пользователь.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Оплаты этой записи: их может быть несколько — например, неудачная попытка,
     * затем успешная, а потом возврат.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'registration_id');
    }

    /**
     * Оплата, которую показываем в списках: успешная, иначе последняя по времени.
     */
    public function displayedPayment(): ?Payment
    {
        $payments = $this->relationLoaded('payments')
            ? $this->payments
            : $this->payments()->get();

        return $payments->firstWhere('status', PaymentStatuses::paid)
            ?? $payments->sortByDesc('created_at')->first();
    }

    /**
     * Запись оплачена.
     */
    public function isPaid(): bool
    {
        return $this->displayedPayment()?->isPaid() ?? false;
    }

    /**
     * Оплата, удерживающая запись от отмены, если она есть.
     *
     * Возвращённая оплата не держит: деньги уже вернули посетителю.
     */
    public function holdingPayment(): ?Payment
    {
        $payments = $this->relationLoaded('payments')
            ? $this->payments
            : $this->payments()->get();

        return $payments->first(fn (Payment $payment) => $payment->holdsRegistration());
    }
}
