<?php

namespace App\Services\Users;

/**
 * Um cadastro parecido com o que se procura, com a nota (0–100) e os motivos em português.
 */
final class UserMatch
{
    /**
     * @param list<string> $reasons
     */
    public function __construct(
        public readonly string $userId,
        public readonly int $score,
        public readonly array $reasons,
    ) {
    }

    /** probable (provavelmente a mesma pessoa) · similar (parecido) · weak (talvez). */
    public function level(): string
    {
        return match (true) {
            $this->score >= UserIdentityMatcher::PROBABLE => 'probable',
            $this->score >= UserIdentityMatcher::SIMILAR  => 'similar',
            default                                       => 'weak',
        };
    }

    public function levelLabel(): string
    {
        return match ($this->level()) {
            'probable' => 'Provavelmente a mesma pessoa',
            'similar'  => 'Parecido',
            default    => 'Talvez',
        };
    }

    public function tone(): string
    {
        return match ($this->level()) {
            'probable' => 'red',
            'similar'  => 'amber',
            default    => 'muted',
        };
    }
}
