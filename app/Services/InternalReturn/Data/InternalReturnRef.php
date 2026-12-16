<?php

namespace App\Services\InternalReturn\Data;

use App\Services\InternalReturn\Exceptions\InternalReturnException;

/**
 * Identidade de um RI fora do módulo. As origens e telas guardam e passam só isto, nunca o model.
 */
final class InternalReturnRef
{
    public function __construct(public readonly int $id)
    {
        if ($id <= 0) {
            throw InternalReturnException::invalidData('Referência de RI inválida.');
        }
    }

    public static function of(int $id): self
    {
        return new self($id);
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
