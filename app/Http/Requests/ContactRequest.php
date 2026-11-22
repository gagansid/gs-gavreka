<?php

namespace App\Http\Requests;

use App\Services\Turnstile;
use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'message' => ['required', 'string', 'min:10', 'max:10000', function ($attribute, $value, $fail) {
                if (is_string($value) && preg_match_all('~https?://|www\.~i', $value) > 5) {
                    $fail(__('site.contact_links'));
                }
            }],
            'website' => ['nullable', 'string', 'max:0'],
            'form_token' => ['required', 'string', 'max:2048'],
        ];
    }

    protected function passedValidation(): void
    {
        app(Turnstile::class)->verify('contact', $this->input('cf-turnstile-response'), 'cf-turnstile-response');
    }

    public function messages(): array
    {
        return ['form_token.required' => __('site.contact_expired')];
    }

    /** Field names in the page language, so server messages read exactly like the client-side ones. */
    public function attributes(): array
    {
        return ['name' => __('site.name'), 'email' => __('site.email'), 'subject' => __('site.subject'), 'message' => __('site.message')];
    }
}
