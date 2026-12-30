<?php

namespace App\Modules\AuthAccess\Services;

use App\Models\User;
use App\Modules\AuthAccess\Enums\NoticeResult;
use App\Modules\AuthAccess\Mail\AccountInvitationMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Shared\Enums\UserRole;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * Access created by an admin: the client chooses their own password from an emailed link.
 */
final class AccountInvitationService
{
    public static function broker(): PasswordBroker
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('invitations');

        return $broker;
    }

    public static function daysValid(): int
    {
        return intdiv((int) config('auth.passwords.invitations.expire'), 60 * 24);
    }

    /**
     * Uses the contact of the company, so nobody types the same person twice.
     *
     * @throws DomainException
     */
    public function createAccount(Distributor $distributor): User
    {
        return DB::transaction(function () use ($distributor): User {
            $locked = Distributor::query()->whereKey($distributor->id)->lockForUpdate()->firstOrFail();
            $email = Str::lower(trim((string) $locked->contact_email));

            if ($locked->user()->exists()) {
                throw new DomainException('Esta empresa ya tiene cuenta de acceso.');
            }

            if (blank($locked->contact_name) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Escribe y guarda el nombre y el correo del contacto antes de invitarlo.');
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw new DomainException("El correo {$email} ya lo usa otra cuenta.");
            }

            return $this->open($locked->contact_name, $email, UserRole::Distributor, $locked->id);
        });
    }

    /** The caller has already checked that the email and the company are free. */
    public function open(string $name, string $email, UserRole $role, ?int $distributorId): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            // Nobody knows it: the account opens with the invitation.
            'password' => Str::random(40),
            'role' => $role,
            'distributor_id' => $distributorId,
            'is_active' => true,
        ]);
    }

    /** When the invitation still waiting for an answer was sent, or null when there is none. */
    public function sentAt(User $user): ?Carbon
    {
        return $this->sentDates([$user->email])[$user->email] ?? null;
    }

    /**
     * @param  list<string>  $emails
     * @return array<string, Carbon>
     */
    public function sentDates(array $emails): array
    {
        return DB::table((string) config('auth.passwords.invitations.table'))
            ->whereIn('email', $emails)
            ->pluck('created_at', 'email')
            ->map(fn (string $sentAt): Carbon => Carbon::parse($sentAt))
            ->all();
    }

    public function send(User $user): NoticeResult
    {
        try {
            Mail::to($user->email)->send(new AccountInvitationMail($user, self::broker()->createToken($user)));

            return NoticeResult::Sent;
        } catch (Throwable $exception) {
            Log::error('account.invitation.failed', ['user_id' => $user->id, 'error' => $exception->getMessage()]);

            return NoticeResult::Failed;
        }
    }
}
