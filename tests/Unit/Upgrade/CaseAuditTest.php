<?php

// Trava a reintrodução de inconsistências de caixa que só quebram no servidor Linux (o Windows não diferencia caixa):
// classe/namespace x caminho (PSR-4), caminhos que só diferem pela caixa, referências App\… com caixa errada,
// componentes Livewire e views com caixa diferente do arquivo. Auditoria: scripts/upgrade/case-audit.php.
// Corrigir com `git mv` (renomeação só de caixa: passar por um nome intermediário), nunca com exclude-from-classmap.

require_once dirname(__DIR__, 3) . '/scripts/upgrade/case-audit.php';

it('não tem inconsistência de caixa entre classes, namespaces, caminhos, componentes e views', function () {
    $result = (new \Sicode\Upgrade\CaseAudit(dirname(__DIR__, 3)))->run();

    $report = collect($result)->map(fn ($items, $title) => $title . ":\n  " . implode("\n  ", $items))->implode("\n");

    expect($result)->toBe([], "Rode php scripts/upgrade/case-audit.php e corrija:\n" . $report);
})->group('upgrade');
