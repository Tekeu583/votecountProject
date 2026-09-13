<?php

namespace App\Http\Requests\Api\V1\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check() && Auth::user()->can('edit organizations', $this->route('organization'));
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:200', 'unique:organizations,name,'.$this->route('organization')->id],
            'description' => ['nullable', 'string'],
            'email' => ['nullable', 'email', 'max:200'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'phone' => ['nullable', 'string', 'max:20'],
            'website' => ['nullable', 'url'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:active,inactive,suspended'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'une organisation avec ce nom existe déjà.',
            'email.unique' => 'une organisation avec ce email existe déjà.',
            'logo.image' => 'Le fichier du logo doit être une image',
            'logo.max' => 'Le logo ne doit pas dépasser 3 Mo',
            'logo.mimes' => 'Le logo doit être au format jpeg, png, jpg ou webp',
            'banner.image' => 'Le fichier de la bannière doit être une image',
            'banner.max' => 'La bannière ne doit pas dépasser 4 Mo',
            'banner.mimes' => 'La bannière doit être au format jpeg, png, jpg ou webp',
        ];
    }
}
