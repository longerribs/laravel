<?php

namespace App\Modules\Customers\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $customerId = $this->route('customer') ? $this->route('customer')->id : null;

        return [
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'email', 'max:255', Rule::unique('customers')->ignore($customerId)],
            'phone'            => ['required', 'string', 'max:50'],
            'plan_id'          => ['required', 'exists:plans,id'],
            'connection_type'  => ['required', Rule::in(['pppoe', 'hotspot'])],
            'status'           => ['required', Rule::in(['active', 'suspended', 'pending'])],
            // PPPoE provisioning fields (only required when connection_type=pppoe)
            'pppoe_username'   => ['nullable', 'string', 'max:100'],
            'pppoe_password'   => ['nullable', 'string', 'min:6', 'max:100'],
            'router_id'        => ['nullable', 'exists:routers,id'],
        ];
    }
}
