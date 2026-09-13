<?php

namespace App\Http\Requests\Api\V1\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class SubmitKycRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check() && Auth::user()->can('submitKyc', $this->route('organization'));
    }

    public function rules(): array
    {
        return [
            'identity_document_type' => ['required', 'string', 'in:national_id,passport'],
            'identity_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'business_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'legal_representative_name' => ['required', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'identity_document.required' => "La pièce d'identité est requise.",
            'business_document.required' => "Le justificatif d'entreprise est requis.",
            'legal_representative_name.required' => "Le nom du représentant légal est requis.",
            'identity_document_type.required' => "Le type de pièce d'identité est requis.",
            'identity_document_type.in' => "Le type de pièce d'identité doit être soit 'national_id' soit 'passport'.",
            'identity_document.mimes' => "La pièce d'identité doit être au format pdf, jpg, jpeg ou png.",
            'identity_document.max' => "La pièce d'identité ne doit pas dépasser 5 Mo.",
            'business_document.mimes' => "Le justificatif d'entreprise doit être au format pdf, jpg, jpeg ou png.",
            'business_document.max' => "Le justificatif d'entreprise ne doit pas dépasser 5 Mo.",
            'legal_representative_name.max' => "Le nom du représentant légal ne doit pas dépasser 200 caractères.",
        ];
    }
}
