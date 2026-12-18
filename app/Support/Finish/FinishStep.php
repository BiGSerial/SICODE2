<?php

namespace App\Support\Finish;

/**
 * Um passo do "Para encerrar" (docs/PADRAO_TELAS.md §9.1): o que o botão de encerrar exige, na mesma ordem em que ele confere.
 * `check` = exigência (verde quando atendida, amarela quando falta); `final` = a ação de encerrar em si (sempre por último).
 */
final class FinishStep
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $ok,
        public readonly string $hint = '',
        public readonly bool $final = false,
    ) {
    }

    public static function check(string $key, string $label, bool $ok, string $hint = ''): self
    {
        return new self($key, $label, $ok, $hint);
    }

    /** Bloqueio que a pessoa não resolve no formulário (ex.: aguardar o analista): sempre pendente. */
    public static function blocked(string $key, string $label, string $hint = ''): self
    {
        return new self($key, $label, false, $hint);
    }

    public static function final(string $label, string $hint = ''): self
    {
        return new self('encerrar', $label, false, $hint, true);
    }

    public function pending(): bool
    {
        return !$this->ok && !$this->final;
    }
}
