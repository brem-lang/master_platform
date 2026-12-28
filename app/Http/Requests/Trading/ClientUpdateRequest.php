<?php

namespace App\Http\Requests\Trading;

use Illuminate\Foundation\Http\FormRequest;

class ClientUpdateRequest extends FormRequest
{
    /**
     * Only contact details can be edited. Balances and statuses belong to the
     * trading platform.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'full_name' => ['present', 'nullable', 'string', 'max:255'],
            'email' => ['present', 'nullable', 'string', 'email', 'max:255'],
            'phone' => ['present', 'nullable', 'string', 'max:50'],
            'country' => ['present', 'nullable', 'string', 'max:100'],
        ];
    }
}
