<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        $email = Rule::unique('users', 'email');
        if ($user = $this->route('user')) {
            $email->ignore($user);
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', $email],
            'role' => ['required', Rule::enum(UserRole::class)],
            'active' => ['required', 'boolean'],
            'password' => [$user ? 'sometimes' : 'required', 'bail', 'string', 'min:12', 'max:72', function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('La contraseña debe ocupar como máximo 72 bytes.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Ingresa el nombre.',
            'name.max' => 'El nombre admite hasta 120 caracteres.',
            'email.required' => 'Ingresa el correo.',
            'email.email' => 'Ingresa un correo válido.',
            'email.unique' => 'Este correo ya está registrado.',
            'password.required' => 'Ingresa la contraseña.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña admite hasta 72 caracteres.',
            'role.*' => 'Selecciona un rol válido.',
            'active.*' => 'Selecciona un estado válido.',
        ];
    }
}
