<?php

namespace App\Models;

use App\Enums\PaymentStatuses;
use App\Enums\PaymentTypes;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Оплата записи на проведение занятия.
 *
 * Плательщик хранится и отдельным полем: оплату можно будет перепривязать
 * к другой записи, и тогда registration_id изменится, а user_id останется.
 */
#[Fillable(['registration_id', 'user_id', 'status', 'type', 'amount', 'paid_at', 'external_id'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /** В таблице нет updated_at — Eloquent заполняет только created_at. */
    const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatuses::class,
            'type' => PaymentTypes::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * Запись, за которую заплатили.
     */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(LessonRegistration::class, 'registration_id');
    }

    /**
     * Плательщик.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Деньги получены.
     */
    public function isPaid(): bool
    {
        return $this->status === PaymentStatuses::paid;
    }

    /**
     * Держит ли оплата запись от отмены.
     */
    public function holdsRegistration(): bool
    {
        return $this->status->holdsRegistration();
    }
}
