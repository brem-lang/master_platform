<?php

namespace App\Http\Requests\Trading;

use App\Models\Trading\Platform;
use App\Rules\PublicHttpsUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class PlatformRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('url'))) {
            $this->merge(['url' => rtrim(trim($this->input('url')), '/')]);
        }
    }

    /**
     * @return array<string, list<string|Unique|ValidationRule>>
     */
    public function rules(): array
    {
        $platform = $this->route('platform');
        $platform = $platform instanceof Platform ? $platform : null;
        $unique = fn (string $column) => Rule::unique('trading_platforms', $column)->ignore($platform?->id);

        return [
            'name' => ['required', 'string', 'max:100', $unique('name')],
            'url' => ['bail', 'required', 'string', 'max:255', $unique('url'), new PublicHttpsUrl],
            // A saved secret is only ever sent to the address it was entered for.
            'secret' => [$platform?->url === $this->input('url') ? 'nullable' : 'required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['secret.required' => 'Enter the secret for this address.'];
    }
}
