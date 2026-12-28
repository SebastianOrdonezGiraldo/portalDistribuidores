<?php

namespace App\View\Composers;

use Illuminate\View\View;

class SupportContactComposer
{
    public function compose(View $view): void
    {
        $view->with(SupportContactData::forView());
    }
}
