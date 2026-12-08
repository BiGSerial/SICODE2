<?php

namespace App\Services\ProjectValidation;

use App\Models\User;

/**
 * Validação de projetos (ES; só existe onde `SicodeRules::projectValidationEnabled()`): o que cada perfil pode ver e fazer.
 * As três telas (Obras à validar, Em validação, Validados) são as mesmas para o Responsável e para a Engenharia; a diferença
 * vive só aqui, decidida no servidor e conferida de novo em cada ação (nunca pela view).
 *
 * Responsável (`responsible.*`): assume obras para validar (e, sem PDF do projeto, abre retorno "ANEXAR PDF" ao Desenho),
 * vê só o trabalho dos usuários visíveis na hierarquia (`visibleUserIdsForWork`, superadm vê tudo) e não vê as validações tácitas
 * no "Em validação".
 * Engenharia (`engineers.analises.*`): vê todas as validações, vê na fila as obras já assumidas (com o validador) e o atalho
 * "Sem atribuição", filtra por validador e remove a atribuição de uma obra. Assume uma obra por vez, sem o retorno automático.
 */
final class ProjectValidationProfile
{
    public const RESPONSIBLE = 'responsible';

    public const ENGINEER = 'engineer';

    private function __construct(public readonly string $key)
    {
    }

    public static function make(string $key): self
    {
        return new self($key === self::ENGINEER ? self::ENGINEER : self::RESPONSIBLE);
    }

    public function isEngineer(): bool
    {
        return $this->key === self::ENGINEER;
    }

    /** Gate que libera a tela (o mesmo da rota) e toda ação do componente. */
    public function gate(): string
    {
        return $this->isEngineer() ? 'engineer' : 'responsible';
    }

    public function allows(?User $user): bool
    {
        return (bool) $user?->can($this->gate());
    }

    public function label(): string
    {
        return $this->isEngineer() ? 'Engenharia' : 'Responsável';
    }

    // ── Obras à validar ─────────────────────────────────────────────────────

    /** Engenharia: a fila mostra também as obras já assumidas (ainda não aprovadas), com o validador. */
    public function listShowsAssumed(): bool
    {
        return $this->isEngineer();
    }

    /** Responsável: OV com PZE 25 fica fora da fila (regra do legado; a Engenharia nunca teve). */
    public function listExcludesPze25(): bool
    {
        return !$this->isEngineer();
    }

    /** Atalho "Sem atribuição" (só faz sentido onde a fila mostra as assumidas). */
    public function hasNoAttributionToggle(): bool
    {
        return $this->isEngineer();
    }

    /** "Assumir selecionadas" (em lote). A Engenharia assume uma obra por vez. */
    public function canAssumeInBulk(): bool
    {
        return !$this->isEngineer();
    }

    /** Ao assumir sem PDF do projeto, abre retorno "ANEXAR PDF" para o Desenho (só o Responsável). */
    public function createsPdfReclaimOnAssume(): bool
    {
        return !$this->isEngineer();
    }

    // ── Em validação / Validados ────────────────────────────────────────────

    /** Escopo por hierarquia: ids dos validadores visíveis; null = sem restrição. */
    public function visibleUserIds(User $user): ?array
    {
        if ($this->isEngineer() || $user->superadm) {
            return null;
        }

        return $user->visibleUserIdsForWork()->map(fn ($id) => (string) $id)->all();
    }

    /** Responsável: a validação tácita (prazo vencido, o sistema decidiu) sai do "Em validação". */
    public function controlExcludesTacit(): bool
    {
        return !$this->isEngineer();
    }

    /** Filtro "Validador" no "Em validação". */
    public function hasValidatorFilter(): bool
    {
        return $this->isEngineer();
    }

    /** "Remover atribuição" de uma obra em validação. */
    public function canRemoveAttribution(): bool
    {
        return $this->isEngineer();
    }

    /** Coluna "Validador" no "Em validação" (o Responsável só a vê se for superadm). */
    public function showsValidatorColumn(?User $user): bool
    {
        return $this->isEngineer() || (bool) $user?->superadm;
    }

    /** Rotas das três telas do perfil (hero e estado vazio). */
    public function routes(): array
    {
        return $this->isEngineer()
            ? ['list' => 'engineers.analises.toAnalise', 'control' => 'engineers.analises.inAnalise', 'history' => 'engineers.analises.analised']
            : ['list' => 'responsible.approve_list', 'control' => 'responsible.approve_control', 'history' => 'responsible.approve_hist'];
    }
}
