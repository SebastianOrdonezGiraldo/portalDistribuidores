<?php

namespace App\Modules\AuthAccess\Services;

use App\Models\User;
use App\Modules\AuthAccess\Enums\NoticeResult;
use App\Modules\Shared\Enums\UserRole;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * What an admin can do with an access account, without ever leaving the portal without admins.
 */
final class AccessAccountService
{
    public function __construct(private readonly AccountInvitationService $invitations) {}

    /**
     * @param  array{name: string, email: string, role: UserRole, distributor_id: int|null}  $data
     *
     * @throws DomainException
     */
    public function update(User $account, array $data, User $admin): void
    {
        DB::transaction(function () use ($account, $data, $admin): void {
            if ($account->isAdmin() && $data['role'] !== UserRole::Admin) {
                $this->ensureCanLoseAdminAccess($account, $admin, 'No puedes cambiar tu propio rol: perderías el acceso a este panel.');
            }

            if ($account->email !== $data['email']) {
                // Links already sent to the old mailbox must stop working.
                $this->forgetLinks($account);
            }

            $account->update($data);
        });
    }

    /** @throws DomainException */
    public function deactivate(User $account, User $admin): void
    {
        DB::transaction(function () use ($account, $admin): void {
            $this->ensureCanLoseAdminAccess($account, $admin, 'No puedes desactivar tu propia cuenta.');
            $this->forgetLinks($account);

            // Open sessions end on their next page (EnsureActiveUser); remembered devices must sign in again.
            $account->forceFill(['is_active' => false, 'remember_token' => Str::random(60)])->save();
        });
    }

    public function reactivate(User $account): void
    {
        $account->update(['is_active' => true]);
    }

    /** @throws DomainException */
    public function delete(User $account, User $admin): void
    {
        DB::transaction(function () use ($account, $admin): void {
            $this->ensureCanLoseAdminAccess($account, $admin, 'No puedes eliminar tu propia cuenta.');

            if ($account->orders()->exists()) {
                throw new DomainException('Esta cuenta tiene pedidos y no se puede eliminar. Desactívala para quitarle el acceso.');
            }

            $this->forgetLinks($account);
            $account->delete();
        });
    }

    /**
     * Invitation for who has not confirmed the email yet; link to change the password for everyone else.
     *
     * @throws DomainException
     */
    public function sendLink(User $account): NoticeResult
    {
        if (! $account->is_active) {
            throw new DomainException('La cuenta está desactivada. Reactívala antes de enviarle un enlace.');
        }

        if ($account->isDistributor() && $account->distributor !== null && ! $account->distributor->isActive()) {
            throw new DomainException('Su empresa no está activa, así que no podría entrar. Activa la empresa primero.');
        }

        return $account->email_verified_at === null
            ? $this->invitations->send($account)
            : $this->sendPasswordLink($account);
    }

    /** @throws DomainException */
    private function sendPasswordLink(User $account): NoticeResult
    {
        try {
            $status = Password::sendResetLink(['email' => $account->email]);
        } catch (Throwable $exception) {
            Log::error('account.password_link.failed', ['user_id' => $account->id, 'error' => $exception->getMessage()]);
            // Otherwise the next attempt would have to wait a minute for an email that never left.
            Password::deleteToken($account);

            return NoticeResult::Failed;
        }

        if ($status === Password::RESET_THROTTLED) {
            throw new DomainException('Ya le enviamos un enlace hace un momento. Espera un minuto para enviar otro.');
        }

        return $status === Password::RESET_LINK_SENT ? NoticeResult::Sent : NoticeResult::Failed;
    }

    /** @throws DomainException */
    private function ensureCanLoseAdminAccess(User $account, User $admin, string $ownAccountMessage): void
    {
        if ($account->is($admin)) {
            throw new DomainException($ownAccountMessage);
        }

        // Locked, so two admins removing each other at the same time cannot both succeed.
        $activeAdmins = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($account->isAdmin() && $activeAdmins->diff([$account->id])->isEmpty()) {
            throw new DomainException('Es el único administrador activo: el portal no puede quedarse sin ninguno.');
        }
    }

    private function forgetLinks(User $account): void
    {
        Password::deleteToken($account);
        AccountInvitationService::broker()->deleteToken($account);
    }
}
