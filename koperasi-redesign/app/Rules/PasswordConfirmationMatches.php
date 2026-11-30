<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

class PasswordConfirmationMatches implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $passwordAttribute = preg_replace('/password_confirmation$/', 'password', $attribute);
        $password = is_string($passwordAttribute) ? Arr::get($this->data, $passwordAttribute) : null;

        if (! is_string($value) || ! is_string($password) || ! hash_equals($password, $value)) {
            $fail('Konfirmasi kata sandi tidak cocok.');
        }
    }
}
