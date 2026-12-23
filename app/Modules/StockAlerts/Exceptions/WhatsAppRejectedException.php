<?php

namespace App\Modules\StockAlerts\Exceptions;

use RuntimeException;

/** Meta refused the message and retrying would not help. */
class WhatsAppRejectedException extends RuntimeException {}
