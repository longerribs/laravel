<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Services\Payments\DarajaClient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTechnicianRequest extends FormRequest
{
    public function authorize(): bool
    {
        $technician = $this->route('technician');
        $tenantId = $this->user()?->tenant_id ?? Tenant::first()?->id;

        return $technician && (int) $technician->tenant_id === (int) $tenantId;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge([
                'phone' => DarajaClient::normalizePhone((string) $this->phone),
            ]);
        }
    }

    public function rules(): array
    {
        $technician = $this->route('technician');
        $tenantId = $this->user()?->tenant_id ?? Tenant::first()?->id;

        return [
            'name'   => ['required', 'string', 'max:150'],
            'phone'  => [
                'required',
                'regex:/^254[17][0-9]{8}$/',
                Rule::unique('technicians', 'phone')
                    ->where(fn ($q) => $q->where('tenant_id', $tenantId))
                    ->ignore($technician?->id),
            ],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'notes'  => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex'  => 'Please enter a valid Kenyan mobile number (e.g. 07XXXXXXXX or +2547XXXXXXXX).',
            'phone.unique' => 'Another technician with this phone number is already registered in this tenant.',
        ];
    }
}

