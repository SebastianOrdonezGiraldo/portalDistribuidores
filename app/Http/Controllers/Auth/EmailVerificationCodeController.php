<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AuthAccess\Mail\DistributorRegistrationNotificationMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\AuthAccess\Services\PendingRegistration;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EmailVerificationCodeController extends Controller
{
    public function __construct(private readonly PendingRegistration $registration) {}

    public function show(): RedirectResponse|View
    {
        $pending = $this->registration->data();

        if (! $pending) {
            return redirect()->route('register');
        }

        return view('auth.verify-email-code', [
            'email' => $pending['email'],
            'resendCooldown' => $this->registration->secondsToResend(),
            'canChangeEmail' => $this->registration->canChangeEmail(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'digits:4']], ['code.*' => 'Escribe los 4 dígitos del código.']);
        $pending = $this->registration->data();

        if (! $pending) {
            return redirect()->route('register');
        }

        $error = $this->registration->codeError($request->string('code')->toString());

        if ($error !== null) {
            return back()->withErrors(['code' => $error]);
        }

        // Someone may have taken the email while this registration was waiting.
        if (User::query()->whereRaw('LOWER(email) = ?', [$pending['email']])->exists()) {
            return redirect()->route('register')->withErrors(['email' => RegisteredUserController::EMAIL_EXISTS]);
        }

        $distributor = DB::transaction(function () use ($pending): Distributor {
            $distributor = Distributor::create([
                'name' => $pending['company_name'],
                'status' => DistributorStatus::PendingReview,
                'nit' => $pending['nit'],
                'address' => $pending['address'] ?? null,
                'city' => $pending['city'],
                'phone' => $pending['phone'],
                'contact_email' => $pending['email'],
                'contact_name' => $pending['name'],
            ]);

            $user = User::create([
                'name' => $pending['name'],
                'email' => $pending['email'],
                'password' => $pending['password'],
                'role' => UserRole::Distributor,
                'distributor_id' => $distributor->id,
                'is_active' => true,
                'privacy_accepted_at' => isset($pending['privacy_accepted_at'])
                    ? Carbon::parse($pending['privacy_accepted_at'])
                    : now(),
                'privacy_policy_version' => $pending['privacy_policy_version']
                    ?? config('legal.privacy_policy_version'),
            ]);
            $user->email_verified_at = now();
            $user->save();

            return $distributor;
        });
        $this->notifyAdvisors($distributor);
        $this->registration->forget();

        return redirect()->route('register.pending')->with('registered_email', $pending['email']);
    }

    public function resend(): RedirectResponse
    {
        $pending = $this->registration->data();

        if (! $pending) {
            return redirect()->route('register');
        }

        if ($this->registration->secondsToResend() > 0) {
            return back()->with('status', 'Espera un momento antes de solicitar otro código.');
        }

        if (! $this->registration->sendCode($pending)) {
            return back()->withErrors(['code' => 'No pudimos reenviar el código. Inténtalo nuevamente en unos segundos.']);
        }

        return back()->with('status', 'Te enviamos un nuevo código de verificación.');
    }

    /** The email was mistyped: fix it without filling the whole form again. */
    public function changeEmail(Request $request): RedirectResponse
    {
        if (! $this->registration->data()) {
            return redirect()->route('register');
        }

        if (! $this->registration->canChangeEmail()) {
            return back()->withErrors(['email' => 'Ya cambiaste el correo varias veces. Escríbenos y te ayudamos.']);
        }

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $email = $request->validate(['email' => RegisteredUserController::emailRules()])['email'];

        if (! $this->registration->changeEmail($email)) {
            return back()->withInput()->withErrors(['email' => 'No pudimos enviar el código a ese correo. Revísalo e inténtalo de nuevo.']);
        }

        return back()->with('status', 'Listo. Enviamos un código nuevo a '.$email.'.');
    }

    /** Nobody owns a new company yet, so every active advisor hears about it. */
    private function notifyAdvisors(Distributor $distributor): void
    {
        $recipients = CommercialAdvisor::query()->where('is_active', true)->pluck('email')
            ->push(config('mail.registration_notification_to'))
            ->map(fn (mixed $email): string => Str::lower(trim((string) $email)))
            ->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique();

        foreach ($recipients as $to) {
            try {
                Mail::to($to)->send(new DistributorRegistrationNotificationMail($distributor));
            } catch (\Throwable $exception) {
                Log::error('distributor.registration_notification_email.failed', [
                    'distributor_id' => $distributor->id,
                    'mailer' => config('mail.default'),
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
