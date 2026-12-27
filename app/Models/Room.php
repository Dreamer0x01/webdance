<?php

namespace App\Models;

use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Зал студии: номер для посетителей, название, описание и вместимость.
 */
#[Fillable(['number', 'name', 'description', 'capacity'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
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
            'number' => 'integer',
            'capacity' => 'integer',
        ];
    }

    /**
     * Проведения занятий, поставленные в этот зал.
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(LessonSchedule::class);
    }

    /**
     * Название для списков: «Зал №3 — Большой (20 чел.)».
     */
    public function label(): string
    {
        return "Зал №{$this->number} — {$this->name} ({$this->capacity} чел.)";
    }
}
