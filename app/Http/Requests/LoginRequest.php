<?php

namespace App\Http\Requests;

use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

class LoginRequest extends FortifyLoginRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            Fortify::username() => ['required', 'string', 'email', 'max:255'],
            // Bcrypt passwords are limited to 72 bytes.
            'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/'],
        ];
    }
}
