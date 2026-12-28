<?php

namespace App\Modules\AuthAccess\Services;

use App\Models\User;
use App\Modules\AuthAccess\Enums\NoticeResult;
use App\Modules\AuthAccess\Mail\DistributorAccountActivatedMail;
use App\Modules\AuthAccess\Mail\DistributorRejectedMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The only way to approve, reject, suspend or reactivate a company.
 */
final class DistributorStatusService
{
    /**
     * @param  string|null  $note  the reason: the client reads it in a rejection, only the team in a suspension
     *
     * @throws DomainException when the step is not possible
     */
    public function change(Distributor $distributor, DistributorStatus $status, ?int $advisorId = null, ?string $note = null): NoticeResult
    {
        $previous = DB::transaction(function () use ($distributor, $status, $advisorId, $note): DistributorStatus {
            $locked = Distributor::query()->whereKey($distributor->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->status;

            if ($previous === $status) {
                return $previous;
            }

            $this->ensurePossible($previous, $status);

            if ($status === DistributorStatus::Active) {
                $locked->commercial_advisor_id = $advisorId ?? $locked->commercial_advisor_id;

                if (! CommercialAdvisor::query()->whereKey($locked->commercial_advisor_id)->where('is_active', true)->exists()) {
                    throw new DomainException('Elige el asesor comercial antes de activar esta empresa.');
                }
            }

            $locked->status = $status;
            $locked->rejection_reason = $status === DistributorStatus::Rejected ? $note : null;
            $locked->statusNote = $note;
            $locked->save();

            return $previous;
        });

        $distributor->refresh();

        if ($previous === $status) {
            return NoticeResult::NotNeeded;
        }

        return match ($status) {
            DistributorStatus::Active => $this->notify($distributor, fn (User $user) => new DistributorAccountActivatedMail(
                $user,
                $distributor,
                reactivated: $previous === DistributorStatus::Suspended,
            )),
            DistributorStatus::Rejected => $this->notify($distributor, fn (User $user) => new DistributorRejectedMail($user, $distributor)),
            default => NoticeResult::NotNeeded,
        };
    }

    /**
     * @throws DomainException
     */
    private function ensurePossible(DistributorStatus $from, DistributorStatus $to): void
    {
        if ($to === DistributorStatus::Rejected && $from !== DistributorStatus::PendingReview) {
            throw new DomainException('Solo se rechazan solicitudes por aprobar. Para quitarle el acceso, suspende la empresa.');
        }

        if ($to === DistributorStatus::Suspended && $from !== DistributorStatus::Active) {
            throw new DomainException('Solo se suspenden empresas activas.');
        }

        if ($to === DistributorStatus::PendingReview) {
            throw new DomainException('Una empresa ya revisada no vuelve a quedar por aprobar.');
        }
    }

    /** @param  callable(User): Mailable  $mail */
    private function notify(Distributor $distributor, callable $mail): NoticeResult
    {
        $user = $distributor->user()->where('is_active', true)->first();

        if (! $user instanceof User || ! filter_var((string) $user->email, FILTER_VALIDATE_EMAIL)) {
            return NoticeResult::NoAccount;
        }

        try {
            Mail::to($user->email)->send($mail($user));

            return NoticeResult::Sent;
        } catch (Throwable $exception) {
            Log::error('distributor.status_email.failed', [
                'distributor_id' => $distributor->id,
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);

            return NoticeResult::Failed;
        }
    }
}
