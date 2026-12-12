<?php

declare(strict_types=1);

namespace App\Http\Requests\Applications;

use App\Application\Actor;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Moderation\SubmitAllyApplicationInput;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Illuminate\Validation\Rule;

/**
 * `POST /ally-applications` (multipart, acuerdo 3): los campos de `SubmitAllyApplicationInput` con su nombre, `languages[]`
 * repetido, `yearsOfExperience` como cadena numérica, los nulos (`transport`, `certifications`) omitidos y un archivo por documento
 * (`ine`, `proof_of_address`, `cv`, `professional_photo`, `tax_certificate`).
 *
 * Aquí solo se valida la FORMA. Las reglas de negocio (nombre de 2 a 80 caracteres, CURP/RFC, experiencia mínima, documentos
 * completos y su firma real) son del caso de uso, que responde con su código (`invalid_curp`, `ally_application_invalid`,
 * `upload_invalid`…).
 */
final class SubmitAllyApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(AllyType::class)],
            'displayName' => ['nullable', 'string', 'max:200'],
            'yearsOfExperience' => ['required', 'integer', 'min:0', 'max:100'],
            'languages' => ['nullable', 'array', 'max:20'],
            'languages.*' => ['nullable', 'string', 'max:60'],
            'transport' => ['nullable', 'string', 'max:200'],
            'certifications' => ['nullable', 'string', 'max:500'],
            'curp' => ['nullable', 'string', 'max:30'],
            'rfc' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * ¿Llegó alguna parte de documento rota (más grande que lo que acepta PHP, cortada, repetida como arreglo)? Se responde
     * `upload_invalid`, igual que un archivo que no pasa la validación del caso de uso.
     */
    public function hasInvalidUpload(): bool
    {
        $parts = $this->allFiles();
        foreach (AllyDocumentType::cases() as $type) {
            $file = $parts[$type->value] ?? null;
            if ($file !== null && (! $file instanceof HttpUploadedFile || ! $file->isValid())) {
                return true;
            }
        }

        return false;
    }

    public function toInput(Actor $actor): SubmitAllyApplicationInput
    {
        $files = [];
        foreach (AllyDocumentType::cases() as $type) {
            $file = $this->file($type->value);
            if ($file instanceof HttpUploadedFile && $file->isValid()) {
                $files[$type->value] = new UploadedFile(
                    fileName: $file->getClientOriginalName(),
                    contentType: (string) $file->getClientMimeType(),
                    data: (string) $file->get(),
                );
            }
        }
        $transport = $this->validated('transport');
        $certifications = $this->validated('certifications');

        return new SubmitAllyApplicationInput(
            actor: $actor,
            type: AllyType::from((string) $this->validated('type')),
            displayName: (string) $this->validated('displayName'),
            yearsOfExperience: (int) $this->validated('yearsOfExperience'),
            languages: array_values(array_filter(
                (array) $this->validated('languages', []),
                static fn (mixed $language): bool => is_string($language),
            )),
            transport: is_string($transport) ? $transport : null,
            certifications: is_string($certifications) ? $certifications : null,
            curp: (string) $this->validated('curp'),
            rfc: (string) $this->validated('rfc'),
            files: $files,
        );
    }
}
