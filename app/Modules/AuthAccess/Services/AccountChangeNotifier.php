<?php

namespace App\Modules\AuthAccess\Services;

use App\Models\User;
use App\Modules\AuthAccess\Mail\AccountChangedMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Queued, and never in the way: the change is already saved when the notice goes out.
 */
final class AccountChangeNotifier
{
    public function passwordChanged(User $user): void
    {
        $this->send($user, $user->email, emailChanged: false);
    }

    /** Goes to the previous email: its owner is the one who has to find out. */
    public function emailChanged(User $user, string $previousEmail): void
    {
        $this->send($user, $previousEmail, emailChanged: true);
    }

    private function send(User $user, string $to, bool $emailChanged): void
    {
        try {
            Mail::to($to)->queue(new AccountChangedMail($user->name, $emailChanged, CarbonImmutable::now()));
        } catch (Throwable $exception) {
            Log::error('account.change_notice.failed', ['user_id' => $user->id, 'error' => $exception->getMessage()]);
        }
    }
}
