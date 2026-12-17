<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SelfSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email:rfc', 'max:255',
                Rule::unique('users', 'email'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    $domain = strtolower(substr(strrchr((string) $value, '@') ?: '', 1));
                    if (in_array($domain, config('signup.blocked_domains'), true)) {
                        $fail(__('Please use a permanent email address.'));
                    }
                },
            ],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'company_name' => ['required', 'string', 'max:255', Rule::unique('companies', 'name')],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'currency' => ['required', 'integer', Rule::exists('currencies', 'id')],
            'accept_terms' => ['accepted'],
        ];
    }
}
