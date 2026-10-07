<?php

namespace App\Concerns;

use App\Enums\DocumentType;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\ExcludeIf;

/**
 * Teléfono y documento del usuario, que piden los perfiles de fotógrafo y de
 * organizador. Con la identidad bloqueada (ya verificada), el documento no
 * se valida ni se guarda: se excluye de los datos validados.
 *
 * Se usa en Form Requests.
 */
trait IdentityValidationRules
{
    /**
     * Normaliza lo que la gente escribe: «300 123 4567», «+57 300…»,
     * «1.020.304.050».
     */
    protected function prepareIdentityForValidation(): void
    {
        $phone = preg_replace('/\D/', '', (string) $this->input('phone'));

        if (strlen($phone) === 12 && str_starts_with($phone, '57')) {
            $phone = substr($phone, 2);
        }

        $this->merge([
            'phone' => $phone,
            'document_number' => strtoupper((string) preg_replace('/[\s.\-]/', '', (string) $this->input('document_number'))),
        ]);
    }

    /**
     * Datos validados. Con la identidad bloqueada, el documento llega en null
     * y no se toca.
     *
     * @return array{phone: string, document_type: DocumentType|null, document_number: string|null}
     */
    public function identityData(): array
    {
        $locked = $this->user()->identityIsLocked();

        return [
            'phone' => $this->string('phone')->toString(),
            'document_type' => $locked ? null : $this->enum('document_type', DocumentType::class),
            'document_number' => $locked ? null : $this->string('document_number')->toString(),
        ];
    }

    /**
     * @return array<string, array<int, ValidationRule|array<mixed>|string|ExcludeIf>>
     */
    protected function identityRules(User $user): array
    {
        $locked = $user->identityIsLocked();
        $type = DocumentType::tryFrom((string) $this->input('document_type'));

        return [
            'phone' => ['required', 'string', 'regex:/^3\d{9}$/'],
            'document_type' => [Rule::excludeIf($locked), 'required', Rule::enum(DocumentType::class)],
            'document_number' => [
                Rule::excludeIf($locked),
                'required',
                'string',
                'regex:'.($type ?? DocumentType::CitizenshipCard)->numberPattern(),
            ],
        ];
    }
}
