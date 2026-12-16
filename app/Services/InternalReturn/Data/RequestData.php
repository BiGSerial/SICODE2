<?php

namespace App\Services\InternalReturn\Data;

use App\Services\InternalReturn\Exceptions\InternalReturnException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Pedido de RI feito por uma origem (docs/ri/PLANO_RI.md §3.4).
 *
 * Origem = quem pediu (requestedBy) e onde pediu (originKey). O tipo de solicitação e a rota
 * origem → destino são validados pelo módulo contra a configuração, não aqui.
 */
final class RequestData
{
    /** @var list<UploadedFile> */
    public readonly array $attachments;

    public function __construct(
        public readonly int $noteId,
        public readonly string $originKey,
        public readonly string $requestedBy,
        public readonly string $destinationServiceId,
        public readonly string $message,
        public readonly ?int $requestTypeId = null,
        public readonly ?string $category = null,
        public readonly ?int $subcategoryId = null,
        public readonly ?Model $originSubject = null,
        public readonly ?int $originProductionId = null,
        array $attachments = [],
        // Executor indicado pela origem (decisão 18): vale se estiver ativo na atividade; senão, a regra do último contato.
        public readonly ?string $preferredExecutorId = null,
        // O solicitante é despachante do destino e já escolheu o executor: vai direto para ele, sem a regra do último contato.
        public readonly bool $assignNow = false,
    ) {
        if ($noteId <= 0 || trim($requestedBy) === '') {
            throw InternalReturnException::invalidData('Nota/OV e solicitante são obrigatórios para abrir um RI.');
        }

        if (trim($originKey) === '' || trim($destinationServiceId) === '') {
            throw InternalReturnException::invalidData('Origem e atividade de destino são obrigatórias para abrir um RI.');
        }

        if (trim($message) === '') {
            throw InternalReturnException::invalidData('Descreva o que precisa ser corrigido no RI.');
        }

        $this->attachments = Attachments::normalize($attachments);
    }
}
