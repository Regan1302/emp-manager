<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'organisation' => trim((string) $this->input('organisation')),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:200'],
            'organisation' => ['required', 'string', 'max:120'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter your full name.',
            'email.required' => 'Enter your work email.',
            'email.email' => 'Enter a valid work email.',
            'email.unique' => 'An account with this email already exists. Sign in instead.',
            'password.required' => 'Choose a password.',
            'password.min' => 'Use at least 8 characters.',
            'organisation.required' => 'Enter your organisation’s name.',
        ];
    }
}
