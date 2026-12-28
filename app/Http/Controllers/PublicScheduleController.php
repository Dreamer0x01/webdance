<?php

namespace App\Http\Controllers;

use App\Enums\LessonStatuses;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\User;
use App\Payments\Contracts\Exceptions\PaymentGatewayException;
use App\Services\Auth\VisitorRegistrar;
use App\Services\Payments\RegistrationPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Страницы проведения занятия по публичной метке — для QR-кодов и пересылки ссылки.
 *
 * Вход в систему здесь не требуется: ссылка защищена тем, что её не подобрать.
 * Поэтому ни одна из этих страниц не показывает чужие персональные данные —
 * только сведения о самом занятии.
 */
class PublicScheduleController extends Controller
{
    public function __construct(private readonly VisitorRegistrar $visitors) {}

    /**
     * Страница записи на занятие.
     */
    public function show(LessonSchedule $schedule): View
    {
        return view('public.schedule-signup', $this->pageData($schedule));
    }

    /**
     * Записать посетителя: найти его по телефону или логину либо завести нового.
     */
    public function register(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'nickname' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [
            'login.required' => 'Укажите телефон или логин.',
        ]);

        if ($error = $this->signupBlocker($schedule))
        {
            return redirect()->route('public.schedule.show', $schedule)->with('warning', $error);
        }

        $user = $this->resolveVisitor($data['login'], $data['nickname'] ?? null);

        $registration = LessonRegistration::firstOrCreate(
            [
                'scheduled_lesson_id' => $schedule->id,
                'user_id' => $user->id,
            ],
            ['comment' => $data['comment'] ?? null],
        );

        $message = $registration->wasRecentlyCreated
            ? 'Вы записаны на занятие. Осталось оплатить участие.'
            : 'Вы уже были записаны на это занятие.';

        return redirect()->route('public.schedule.payment', $schedule)->with('status', $message);
    }

    /**
     * Страница оплаты занятия.
     *
     * Вошедшему посетителю показывается состояние его собственной оплаты, чтобы
     * оплаченное занятие не предлагалось оплатить ещё раз. Гостю состояние
     * показать не из чего — он не опознан, и кнопка остаётся; попытка оплатить
     * уже оплаченное всё равно будет отклонена при отправке формы.
     */
    public function payment(Request $request, LessonSchedule $schedule): View
    {
        $registration = null;

        if ($user = $request->user())
        {
            $registration = LessonRegistration::query()
                ->where('scheduled_lesson_id', $schedule->id)
                ->where('user_id', $user->id)
                ->with('payments')
                ->first();
        }

        return view('public.schedule-payment', [
            ...$this->pageData($schedule),
            'registration' => $registration,
            'payment' => $registration?->displayedPayment(),
        ]);
    }

    /**
     * Отправить плательщика на страницу кассы.
     *
     * Кто платит, определяется так же, как при записи: по входу в систему либо
     * по введённому телефону или логину — страница открыта без авторизации.
     */
    public function pay(
        Request $request,
        LessonSchedule $schedule,
        RegistrationPaymentService $payments,
    ): RedirectResponse {
        $user = $request->user() ?? $this->visitorFrom($request);

        $registration = LessonRegistration::query()
            ->where('scheduled_lesson_id', $schedule->id)
            ->where('user_id', $user->id)
            ->first();

        if ($registration === null)
        {
            return redirect()->route('public.schedule.show', $schedule)
                ->with('warning', 'Сначала запишитесь на занятие, потом его можно будет оплатить.');
        }

        try
        {
            $started = $payments->start(
                registration: $registration,
                returnUrl: route('public.schedule.payment', $schedule->uuid),
            );
        }
        catch (PaymentGatewayException $e)
        {
            Log::error('Не удалось создать платёж', [
                'registration_id' => $registration->id,
                'message' => $e->getMessage(),
            ]);

            return redirect()->route('public.schedule.payment', $schedule)
                ->with('warning', 'Касса сейчас недоступна. Попробуйте оплатить чуть позже.');
        }

        if ($started->confirmationUrl === null)
        {
            return redirect()->route('public.schedule.payment', $schedule)
                ->with('status', 'Это занятие уже оплачено.');
        }

        return redirect()->away($started->confirmationUrl);
    }

    /**
     * Общие данные обеих страниц.
     */
    private function pageData(LessonSchedule $schedule): array
    {
        $schedule->load(['lesson', 'room'])->loadCount('registrations');

        return [
            'schedule' => $schedule,
            'seatsLeft' => max(0, $schedule->max_students - $schedule->registrations_count),
            'blocker' => $this->signupBlocker($schedule),
        ];
    }

    /**
     * Посетитель по введённому телефону или логину — для гостя.
     *
     * Нового здесь не заводим: оплачивать можно только существующую запись,
     * а значит и учётная запись уже есть.
     */
    private function visitorFrom(Request $request): User
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
        ], [
            'login.required' => 'Укажите телефон или логин, на который сделана запись.',
        ]);

        return $this->visitors->findExisting($data['login']) ?? throw ValidationException::withMessages([
            'login' => 'Мы не нашли такого телефона или логина. Проверьте написание.',
        ]);
    }

    /**
     * Найти посетителя или завести нового.
     *
     * По логину нового не заводим: без телефона учётной записи не бывает,
     * а телефон в этом случае неизвестен.
     */
    private function resolveVisitor(string $login, ?string $nickname): User
    {
        if ($existing = $this->visitors->findExisting($login))
        {
            return $existing;
        }

        if (! $this->visitors->looksLikePhone($login))
        {
            throw ValidationException::withMessages([
                'login' => 'Такого логина нет. Укажите номер телефона — заведём учётную запись.',
            ]);
        }

        return $this->visitors->register($login, $nickname);
    }

    /**
     * Причина, по которой записаться нельзя, или null.
     */
    private function signupBlocker(LessonSchedule $schedule): ?string
    {
        if ($schedule->lesson->status !== LessonStatuses::published)
        {
            return 'Занятие недоступно для записи.';
        }

        if ($schedule->start_time->isPast())
        {
            return 'Это занятие уже прошло.';
        }

        if ($schedule->registrations()->count() >= $schedule->max_students)
        {
            return 'Свободных мест не осталось.';
        }

        return null;
    }
}
