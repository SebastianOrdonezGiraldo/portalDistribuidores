<?php

namespace App\View\Composers;

use Illuminate\View\View;

/**
 * Shared data for layouts.guest: support contact.
 */
class GuestLayoutComposer
{
    public function compose(View $view): void
    {
        $view->with(SupportContactData::forView());
    }
}
