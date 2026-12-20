<?php

namespace App\Http\Requests\Api\V1\CandidateApplications;

use App\Models\Category;
use App\Models\Election;
use Illuminate\Foundation\Http\FormRequest;

class SubmitCandidateApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Election $election */
        $election = $this->route('election');

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', 'in:male,female,other'],
            'photo' => ['nullable', 'image', 'max:5120', 'mimes:jpeg,png,jpg'],
            'manifesto' => ['nullable', 'string', 'max:5000'],
            'slogan' => ['nullable', 'string', 'max:200'],
            'bio' => ['nullable', 'string', 'max:500'],
            'identity_document' => ['nullable', 'file', 'max:5120', 'mimes:jpeg,png,jpg,pdf'],
            'category_uuid' => [
                $election->has_categories ? 'required' : 'nullable',
                function ($attribute, $value, $fail) use ($election) {
                    if (! $election->has_categories && filled($value)) {
                        $fail('Cette élection n’accepte pas de catégorie pour les candidatures.');

                        return;
                    }
                    if ($election->has_categories && blank($value)) {
                        $fail('Veuillez choisir une catégorie.');

                        return;
                    }
                    if (filled($value) && ! Category::query()
                        ->where('uuid', $value)
                        ->where('election_id', $election->id)
                        ->where('status', 'active')
                        ->exists()) {
                        $fail('La catégorie sélectionnée n’est pas disponible pour cette élection.');
                    }
                },
            ],
        ];
    }

    public function resolveCategoryId(): ?int
    {
        if (! $this->filled('category_uuid')) {
            return null;
        }

        /** @var Election $election */
        $election = $this->route('election');

        return Category::query()
            ->where('uuid', $this->input('category_uuid'))
            ->where('election_id', $election->id)
            ->where('status', 'active')
            ->value('id');
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'Le prénom est requis',
            'last_name.required' => 'Le nom est requis',
            'email.required' => 'L\'email est requis',
            'email.email' => 'Format d\'email invalide',
            'photo.image' => 'La photo doit être une image',
            'photo.max' => 'La photo ne doit pas dépasser 5MB',
            'manifesto.max' => 'Le manifeste ne doit pas dépasser 5000 caractères',
            'slogan.max' => 'Le slogan ne doit pas dépasser 200 caractères',
            'bio.max' => 'La bio ne doit pas dépasser 500 caractères',
        ];
    }
}
