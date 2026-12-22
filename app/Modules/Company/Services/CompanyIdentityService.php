<?php

namespace App\Modules\Company\Services;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Mail\CompanyIdentityRequestMail;
use App\Modules\Company\Models\CompanyIdentityRequest;
use App\Modules\Orders\Services\AdvisorProvider;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Legal name and NIT only change with an admin's permission.
 */
final class CompanyIdentityService
{
    public function __construct(private readonly AdvisorProvider $advisors) {}

    /**
     * @throws DomainException when nothing changes or another request is waiting
     */
    public function request(Distributor $distributor, User $user, string $name, string $nit, string $reason): CompanyIdentityRequest
    {
        $request = DB::transaction(function () use ($distributor, $user, $name, $nit, $reason): CompanyIdentityRequest {
            $locked = Distributor::query()->whereKey($distributor->id)->lockForUpdate()->firstOrFail();

            if ($locked->identityRequests()->pending()->exists()) {
                throw new DomainException('Ya tienes una solicitud en revisión. Espera la respuesta antes de enviar otra.');
            }

            if ($locked->name === $name && $locked->nit === $nit) {
                throw new DomainException('Escribe la nueva Razón Social o el nuevo NIT: son iguales a los actuales.');
            }

            return $locked->identityRequests()->create([
                'requested_by_user_id' => $user->id,
                'previous_name' => $locked->name,
                'previous_nit' => $locked->nit,
                'name' => $name,
                'nit' => $nit,
                'reason' => $reason,
                'status' => CompanyIdentityRequest::PENDING,
            ]);
        });

        $advisor = $this->advisors->forDistributor($distributor);
        $this->mail($advisor?->email ?: (string) config('mail.registration_notification_to'), $request);

        return $request;
    }

    /**
     * @throws DomainException
     */
    public function approve(CompanyIdentityRequest $request, User $admin): void
    {
        $this->review($request, $admin, CompanyIdentityRequest::APPROVED, null);
    }

    /**
     * @throws DomainException
     */
    public function reject(CompanyIdentityRequest $request, User $admin, string $note): void
    {
        $this->review($request, $admin, CompanyIdentityRequest::REJECTED, $note);
    }

    private function review(CompanyIdentityRequest $request, User $admin, string $decision, ?string $note): void
    {
        $reviewed = DB::transaction(function () use ($request, $admin, $decision, $note): CompanyIdentityRequest {
            $distributor = Distributor::query()->whereKey($request->distributor_id)->lockForUpdate()->firstOrFail();
            $locked = CompanyIdentityRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw new DomainException('Esta solicitud ya fue respondida.');
            }

            if ($decision === CompanyIdentityRequest::APPROVED) {
                $taken = Distributor::query()->where('nit', $locked->nit)->whereKeyNot($distributor->id)->exists();

                if ($taken) {
                    throw new DomainException("El NIT {$locked->nit} ya lo tiene otra empresa. Revísalo antes de aprobar.");
                }

                $distributor->update(['name' => $locked->name, 'nit' => $locked->nit]);
            }

            $locked->update([
                'status' => $decision,
                'reviewed_by_user_id' => $admin->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            return $locked;
        });

        $this->mail((string) ($reviewed->requester->email ?? $reviewed->distributor?->contact_email), $reviewed);
    }

    private function mail(string $to, CompanyIdentityRequest $request): void
    {
        if (! filter_var(trim($to), FILTER_VALIDATE_EMAIL)) {
            Log::warning('company.identity_request.no_recipient', ['request_id' => $request->id]);

            return;
        }

        try {
            Mail::to(trim($to))->queue(new CompanyIdentityRequestMail($request));
        } catch (Throwable $exception) {
            Log::error('company.identity_request.mail_failed', [
                'request_id' => $request->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
