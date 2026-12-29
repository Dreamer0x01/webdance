<?php

namespace App\Http\Controllers;

use App\Enums\LessonStatuses;
use App\Models\LessonRegistration;
use App\Models\LessonSchedule;
use App\Models\User;
use App\Payments\Contracts\Exceptions\PaymentGatewayException;
use App\Services\Auth\JwtService;
use App\Services\Auth\TokenCookies;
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
 *
 * Посетителя, которого завели прямо здесь, страница сразу авторизует: он только
 * что подтвердил владение номером тем, что пришёл по ссылке, и учётная запись
 * пустая. Существующего — нет: иначе по известному чужому номеру можно было бы
 * войти в чужой кабинет.
 */
class PublicScheduleController extends Controller
{
    public function __construct(
        private readonly VisitorRegistrar $visitors,
        private readonly JwtService $jwt,
        private readonly TokenCookies $cookies,
    ) {}

    /**
     * Страница записи на занятие — без оплаты.
     *
     * Здесь можно записаться, отменить запись или перейти к оплате; сама оплата
     * живёт на отдельной странице.
     */
    public function show(Request $request, LessonSchedule $schedule): View
    {
        $registration = $request->user() === null
            ? null
            : $this->registrationOf($schedule, $request->user());

        return view('public.schedule-signup', [
            ...$this->pageData($schedule),
            'registration' => $registration,
            'payment' => $registration?->displayedPayment(),
            'holdingPayment' => $registration?->holdingPayment(),
        ]);
    }

    /**
     * Записать посетителя — без оплаты.
     *
     * Гость называет телефон или логин, вошедший уже известен. Оплатить можно
     * потом, на соседней странице.
     */
    public function register(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isNew = false;

        $data = $request->validate([
            'login' => [$user === null ? 'required' : 'nullable', 'string', 'max:255'],
            'nickname' => ['nullable', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [
            'login.required' => 'Укажите телефон или логин.',
        ]);

        if ($error = $this->signupBlocker($schedule))
        {
            return redirect()->route('public.schedule.show', $schedule->uuid)->with('warning', $error);
        }

        if ($user === null)
        {
            [$user, $isNew] = $this->resolveVisitor($data['login'], $data['nickname'] ?? null);
        }

        $registration = LessonRegistration::firstOrCreate(
            [
                'scheduled_lesson_id' => $schedule->id,
                'user_id' => $user->id,
            ],
            ['comment' => $data['comment'] ?? null],
        );

        $message = $registration->wasRecentlyCreated
            ? 'Вы записаны на занятие. Оплатить участие можно здесь же.'
            : 'Вы уже были записаны на это занятие.';

        $response = $this->withLogin(
            redirect()->route('public.schedule.show', $schedule->uuid),
            $user,
            $isNew,
        )->with('status', $message);

        if (! $isNew && $this->visitors->hasTechnicalEmail($user))
        {
            // Учётка заведена раньше по такому же короткому пути — подскажем,
            // как попасть в кабинет, раз пароля у человека нет.
            $response->with('warning', 'Чтобы видеть свои записи в кабинете, войдите по коду из СМС.');
        }

        return $response;
    }

    /**
     * Отменить запись с этой же страницы.
     *
     * Только для вошедшего: иначе по чужому номеру можно было бы отменять
     * чужие записи.
     */
    public function cancel(Request $request, LessonSchedule $schedule): RedirectResponse
    {
        $back = redirect()->route('public.schedule.show', $schedule->uuid);
        $user = $request->user();

        if ($user === null)
        {
            return $back->with('warning', 'Чтобы отменить запись, войдите по коду из СМС.');
        }

        $registration = $this->registrationOf($schedule, $user);

        if ($registration === null)
        {
            return $back->with('warning', 'Вы не записаны на это занятие.');
        }

        if ($payment = $registration->holdingPayment())
        {
            return $back->with(
                'warning',
                'Отменить запись нельзя: по ней есть оплата — '
                .mb_strtolower($payment->status->label()).', '.(int) $payment->amount.' ₽. '
                .'Обратитесь к администратору для возврата.'
            );
        }

        // Возвращённые оплаты отвязываем, а не удаляем: денежный след должен
        // пережить отмену записи.
        $registration->payments()->update(['registration_id' => null]);
        $registration->delete();

        return $back->with('status', 'Запись отменена.');
    }

    /**
     * Страница оплаты занятия.
     */
    public function payment(Request $request, LessonSchedule $schedule): View
    {
        $data = $this->pageData($schedule);

        $registration = $request->user() === null
            ? null
            : $this->registrationOf($schedule, $request->user());

        return view('public.schedule-payment', [
            ...$data,
            'registration' => $registration,
            'payment' => $registration?->displayedPayment(),
        ]);
    }

    /**
     * Отправить плательщика на страницу кассы.
     *
     * Кто платит, определяется так же, как при записи: по входу в систему либо
     * по введённому телефону. Незнакомый номер здесь тоже заводится — человек
     * пришёл платить, и отправлять его сначала на форму записи незачем.
     */
    public function pay(
        Request $request,
        LessonSchedule $schedule,
        RegistrationPaymentService $payments,
    ): RedirectResponse {
        $user = $request->user();
        $isNew = false;

        if ($user === null)
        {
            $data = $request->validate([
                'login' => ['required', 'string', 'max:255'],
            ], [
                'login.required' => 'Укажите телефон или логин, на который сделана запись.',
            ]);

            [$user, $isNew] = $this->resolveVisitor($data['login'], null);
        }

        $registration = $this->registrationOf($schedule, $user);

        // Пришедшего платить записываем сам: ссылку на оплату присылают и тем,
        // кто ещё не записан.
        if ($registration === null)
        {
            if ($error = $this->signupBlocker($schedule))
            {
                return $this->backToPayment($schedule, $user, $isNew)->with('warning', $error);
            }

            $registration = LessonRegistration::create([
                'scheduled_lesson_id' => $schedule->id,
                'user_id' => $user->id,
            ]);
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

            return $this->backToPayment($schedule, $user, $isNew)
                ->with('warning', 'Касса сейчас недоступна. Попробуйте оплатить чуть позже.');
        }

        if ($started->confirmationUrl === null)
        {
            return $this->backToPayment($schedule, $user, $isNew)
                ->with('status', 'Это занятие уже оплачено.');
        }

        return $this->withLogin(redirect()->away($started->confirmationUrl), $user, $isNew);
    }

    /**
     * Возврат на страницу оплаты, сохраняя авторизацию нового посетителя.
     */
    private function backToPayment(LessonSchedule $schedule, User $user, bool $isNew): RedirectResponse
    {
        return $this->withLogin(
            redirect()->route('public.schedule.payment', $schedule->uuid),
            $user,
            $isNew,
        );
    }

    /**
     * Выдать токены только что заведённому посетителю.
     */
    private function withLogin(RedirectResponse $response, User $user, bool $isNew): RedirectResponse
    {
        if (! $isNew)
        {
            return $response;
        }

        foreach ($this->cookies->forPair($this->jwt->issuePair($user)) as $cookie)
        {
            $response->withCookie($cookie);
        }

        return $response;
    }

    /**
     * Запись этого посетителя на это проведение.
     */
    private function registrationOf(LessonSchedule $schedule, User $user): ?LessonRegistration
    {
        return LessonRegistration::query()
            ->where('scheduled_lesson_id', $schedule->id)
            ->where('user_id', $user->id)
            ->with('payments')
            ->first();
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
     * Найти посетителя или завести нового.
     *
     * Возвращает пару: сам посетитель и признак того, что учётку завели сейчас —
     * по нему решается, можно ли его сразу авторизовать.
     *
     * По логину нового не заводим: без телефона учётной записи не бывает,
     * а телефон в этом случае неизвестен.
     *
     * @return array{User, bool}
     */
    private function resolveVisitor(string $login, ?string $nickname): array
    {
        if ($existing = $this->visitors->findExisting($login))
        {
            return [$existing, false];
        }

        if (! $this->visitors->looksLikePhone($login))
        {
            throw ValidationException::withMessages([
                'login' => 'Такого логина нет. Укажите номер телефона — заведём учётную запись.',
            ]);
        }

        return [$this->visitors->register($login, $nickname), true];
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
