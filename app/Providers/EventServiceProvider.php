<?php

namespace App\Providers;

use App\Modules\AuthAccess\Listeners\RecordLastLogin;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Listeners\GenerateOrderPdfListener;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        OrderPlaced::class => [
            GenerateOrderPdfListener::class,
        ],
        Login::class => [
            RecordLastLogin::class,
        ],
    ];
}
