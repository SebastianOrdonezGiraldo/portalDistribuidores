<?php

namespace App\Modules\Admin\Http\Requests;

use App\Models\User;

class UpdateUserRequest extends StoreUserRequest
{
    protected function editedAccount(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
