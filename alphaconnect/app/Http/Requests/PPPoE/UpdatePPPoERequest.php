<?php

namespace App\Http\Requests\PPPoE;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePPPoERequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization handled in controller
    }

    public function rules(): array
    {
        $pppoeId = $this->route('id');
        $tenantId = auth()->user()->current_tenant_id;

        return [
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:150',
                'regex:/^[a-z0-9\-_]+$/i',
                "unique:pppoe_services,username,{$pppoeId},id,tenant_id,{$tenantId}",
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:32'],
            'mac_address' => [
                'nullable',
                'string',
                'regex:/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/',
            ],
            'static_ip' => [
                'nullable',
                'string',
                'regex:/^(\d{1,3}\.){3}\d{1,3}$/',
            ],
            'service_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username can only contain letters, numbers, hyphens, and underscores',
            'username.unique' => 'This username is already in use',
            'password.min' => 'Password must be at least 8 characters',
            'mac_address.regex' => 'MAC address must be in format XX:XX:XX:XX:XX:XX',
            'static_ip.regex' => 'Please enter a valid IP address',
        ];
    }

    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);
        if (is_array($validated)) {
            return array_filter($validated, fn($value) => !is_null($value));
        }
        return $validated;
    }
}
