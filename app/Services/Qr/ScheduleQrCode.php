<?php

namespace App\Services\Qr;

use App\Models\LessonSchedule;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Storage;

/**
 * QR-код публичной ссылки на проведение занятия.
 *
 * Картинка рисуется на сервере и сохраняется файлом, а не собирается скриптом
 * в браузере: страницу с таким кодом можно переслать копипастом или вложить
 * в письмо, и получатель увидит именно изображение.
 */
class ScheduleQrCode
{
    private const DISK = 'qr';

    /**
     * Публичный адрес картинки; если файла нет, он создаётся на месте.
     *
     * Благодаря этому каталог с кодами можно спокойно потерять при выкладке
     * или вычистить вручную — следующее обращение к странице восстановит файл.
     */
    public function url(LessonSchedule $schedule): string
    {
        $path = $this->path($schedule);

        if (! Storage::disk(self::DISK)->exists($path))
        {
            $this->generate($schedule);
        }

        return Storage::disk(self::DISK)->url($path);
    }

    /**
     * Нарисовать и сохранить картинку, перезаписав прежнюю.
     */
    public function generate(LessonSchedule $schedule): string
    {
        $result = (new Builder(
            writer: new PngWriter,
            data: route('public.schedule.show', $schedule->uuid),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 320,
            margin: 16,
        ))->build();

        $path = $this->path($schedule);

        Storage::disk(self::DISK)->put($path, $result->getString());

        return $path;
    }

    /**
     * Удалить картинку — например, когда проведение убрали из расписания.
     */
    public function forget(LessonSchedule $schedule): void
    {
        Storage::disk(self::DISK)->delete($this->path($schedule));
    }

    /**
     * Имя файла внутри диска — по метке проведения.
     */
    private function path(LessonSchedule $schedule): string
    {
        return $schedule->uuid.'.png';
    }
}
