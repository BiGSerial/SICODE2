<?php

namespace App\Services\InternalReturn\Data;

use App\Services\InternalReturn\Exceptions\InternalReturnException;
use Illuminate\Http\UploadedFile;

/**
 * Acréscimo do solicitante ao próprio RI ativo (decisão 17). Se o executor já iniciou,
 * o módulo reabre o prazo do destino a partir do complemento.
 */
final class ComplementData
{
    /** @var list<UploadedFile> */
    public readonly array $attachments;

    public function __construct(
        public readonly string $message,
        public readonly ?string $category = null,
        public readonly ?int $subcategoryId = null,
        array $attachments = [],
    ) {
        if (trim($message) === '' && $attachments === []) {
            throw InternalReturnException::invalidData('O complemento precisa de texto ou anexo.');
        }

        $this->attachments = Attachments::normalize($attachments);
    }
}
