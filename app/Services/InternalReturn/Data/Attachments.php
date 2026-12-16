<?php

namespace App\Services\InternalReturn\Data;

use App\Services\InternalReturn\Exceptions\InternalReturnException;
use Illuminate\Http\UploadedFile;

/** Anexos de um pedido, complemento, entrega ou mensagem. A gravação física é do FileUploadService. */
final class Attachments
{
    /** @return list<UploadedFile> */
    public static function normalize(array $files): array
    {
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                throw InternalReturnException::invalidData('Anexo inválido no RI.');
            }
        }

        return array_values($files);
    }
}
