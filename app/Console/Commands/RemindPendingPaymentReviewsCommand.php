<?php

namespace App\Console\Commands;

use App\Modules\Orders\Services\Payment\OrderPaymentService;
use Illuminate\Console\Command;

class RemindPendingPaymentReviewsCommand extends Command
{
    protected $signature = 'payments:remind-review';

    protected $description = 'Recuerda una vez al asesor los comprobantes que siguen sin revisar';

    public function handle(OrderPaymentService $paymentService): int
    {
        $this->info('Recordatorios encolados: '.$paymentService->remindPendingReviews().'.');

        return self::SUCCESS;
    }
}
