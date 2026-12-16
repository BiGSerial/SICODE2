<?php

namespace App\Services\InternalReturn\Data;

use Illuminate\Http\UploadedFile;

/** Entrega do executor: concluir a produção do RI e entregar o RI são a mesma operação. */
final class DeliveryData
{
    /** @var list<UploadedFile> */
    public readonly array $attachments;

    public function __construct(
        public readonly ?string $note = null,
        array $attachments = [],
    ) {
        $this->attachments = Attachments::normalize($attachments);
    }
}
