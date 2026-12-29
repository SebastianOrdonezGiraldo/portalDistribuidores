@props(['user', 'invitationSentAt' => null])

{{--
Component contract:
- Props: account (with distributor loaded) and when its pending invitation was sent, if any.
- Use for: whether the person can enter the portal today and, if not, why.
--}}
@php
    use App\Modules\AuthAccess\Services\AccountInvitationService;
    use App\Modules\Shared\Enums\DistributorStatus;

    $expiresAt = $invitationSentAt?->copy()->addDays(AccountInvitationService::daysValid());
    $companyStatus = $user->isDistributor() ? $user->distributor?->status : null;

    [$variant, $label] = match (true) {
        ! $user->is_active => ['neutral', 'Desactivada'],
        $companyStatus === DistributorStatus::Suspended => ['danger', 'Empresa suspendida'],
        $companyStatus === DistributorStatus::Rejected => ['danger', 'Empresa rechazada'],
        $companyStatus === DistributorStatus::PendingReview => ['warning', 'Empresa por aprobar'],
        $user->email_verified_at !== null => ['success', 'Activa'],
        $expiresAt === null => ['warning', 'Correo sin confirmar'],
        $expiresAt->isPast() => ['warning', 'Invitación vencida'],
        default => ['info', 'Invitada el '.$invitationSentAt->format('d/m/Y')],
    };
@endphp

<x-ui.badge :variant="$variant" {{ $attributes->merge(['class' => 'whitespace-nowrap']) }}>{{ $label }}</x-ui.badge>
