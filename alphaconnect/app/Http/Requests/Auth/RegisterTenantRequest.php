<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawPhone = is_string($this->input('phone')) ? trim(strip_tags($this->input('phone'))) : $this->input('phone');
        $normalizedPhone = is_string($rawPhone) ? preg_replace('/[\s\-\(\)]+/', '', $rawPhone) : $rawPhone;

        $this->merge([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'business_name' => is_string($this->input('business_name')) ? trim(strip_tags($this->input('business_name'))) : $this->input('business_name'),
            'name' => is_string($this->input('name')) ? trim(strip_tags($this->input('name'))) : $this->input('name'),
            'phone' => $normalizedPhone,
        ]);
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^(\+?[1-9]\d{8,14}|0[17]\d{8})$/', 'max:30'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'hp_company_website' => ['nullable', 'max:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'business_name.required' => 'Please enter your ISP or broadband company name.',
            'name.required' => 'Please enter your full administrative name.',
            'email.required' => 'An administrator email address is required.',
            'email.unique' => 'An account with this email address already exists. Please sign in instead.',
            'phone.required' => 'A valid mobile phone number is required for SMS notifications.',
            'phone.regex' => 'Please provide a valid mobile number (e.g. 0712345678 or +254712345678).',
            'password.required' => 'A password is required to secure your account.',
            'password.confirmed' => 'The password confirmation does not match.',
            'hp_company_website.max' => 'Automated bot registration rejected.',
        ];
    }
}
