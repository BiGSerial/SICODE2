<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

/**
 * Corpo de um download que confere o tamanho anunciado (Content-Length). Conexão cortada no meio chega ao PHP como fim
 * de arquivo normal; sem esta conferência, uma cópia ou um ZIP sairia truncado sem erro nenhum.
 */
final class LengthCheckedStream implements StreamInterface
{
    use StreamDecoratorTrait;

    private int $received = 0;

    public function __construct(private StreamInterface $stream, private readonly int $expected)
    {
    }

    public function read($length): string
    {
        $chunk = $this->stream->read($length);
        $this->received += strlen($chunk);

        if ($this->received < $this->expected && $this->stream->eof()) {
            throw new AzureBlobException("Azure: download interrompido ({$this->received} de {$this->expected} bytes).");
        }

        return $chunk;
    }

    public function getSize(): ?int
    {
        return $this->expected;
    }

    public function isSeekable(): bool
    {
        return false;
    }
}
