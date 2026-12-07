<?php

namespace Apex\Landlord\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edit an email template's subject and body (operators edit the copy; the key, the chrome and the
 * available {{ tokens }} are the code's). Was inline in the controller; a Form Request so the screen
 * gets the same rules (D19).
 */
class UpdateEmailTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected static function baseRules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ];
    }

    public static function clientRules(): array
    {
        return array_map(fn (array $rules) => implode('|', $rules), static::baseRules());
    }

    public function rules(): array
    {
        return static::baseRules();
    }
}
