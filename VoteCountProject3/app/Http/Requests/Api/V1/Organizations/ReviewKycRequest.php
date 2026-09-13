<?php

namespace App\Http\Requests\Api\V1\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class ReviewKycRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check() && Auth::user()->can('review organization kyc');
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:verified,rejected'],
            'rejection_reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
        'decision.required'=>"La décision est requise.",
        'decision.in'=>"La décision doit être soit 'verified' soit 'rejected'.",
        'rejection_reason.required_if'=>"La raison du rejet est requise lorsque la décision est 'rejected'.",
        'rejection_reason.max'=>"La raison du rejet ne doit pas dépasser 1000 caractères.",
        ];
    }
}
