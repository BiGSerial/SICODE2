<?php

namespace App\Services\Hiring;

use App\Models\Note;
use App\Services\HiringStatus\HiringStatusBuilder;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnView;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Coluna "Localização" da Consulta de notas/OV da Contratação: onde a obra está agora e com quem. Lê a posição do
 * `HiringStatusBuilder` (a mesma do log gerencial `sicode:hiringStatusLog`), traduzida para o vocabulário da tela:
 *
 *  - Validação de Projetos: aguardando validação (ninguém assumiu) ou em validação (assumida, inclusive com o RI da validação
 *    já concluído: volta para o programador que validava);
 *  - RI {serviço de destino} (RI Desenho, RI Levantamento…): RI aberto, com quem pediu (Validação de Projetos, Contratação ou
 *    viabilidade);
 *  - Empreiteira: viabilidade com a empreiteira;
 *  - Construção: a empreiteira devolveu a viabilidade e o programador da Construção trata;
 *  - Contratação: com a contratante (validada, RI da Contratação concluído, viabilidade aprovada ou região sem validação);
 *  - Construção · disponível para a programação: obra contratada (foi à viabilidade e foi aprovada). Quando entrar o módulo de
 *    Programação, a localização passa a vir dele;
 *  - Inconsistência quando o SAP e o SICODE não batem.
 *
 * O RI vem do módulo (`InternalReturnQuery`): aberto, para a localização, é o que ainda está com o destino (fila ou executor). Entregue
 * já voltou para quem pediu.
 */
class HiringLocation
{
    /** Relações que as regras do `HiringStatusBuilder` leem (nomes em minúsculas, como as regras acessam). */
    private const RELATIONS = [
        'approval.user',
        'approval.reclaims.service',
        'waitings.user',
        'waitings.reclaim.service',
        'viabilities.reclaims.service',
        'viabilities.company',
        'viabilities.engineer',
        'viabilities.orders.operations',
        'orders.operations',
    ];

    public function __construct(private readonly HiringStatusBuilder $builder, private readonly InternalReturnQuery $returns)
    {
    }

    /**
     * Localização de cada nota, por id.
     *
     * @param  Collection<int, int>|array<int, int>  $noteIds
     * @return array<int, array{place: string, detail: ?string, tone: string, icon: string, hint: string}>
     */
    public function forNotes(Collection|array $noteIds): array
    {
        $ids = collect($noteIds)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $returns = $this->returns->forNotes($ids->map(fn ($id) => (int) $id)->all());

        // Viabilidades em ordem de criação: as regras e a localização leem a última (`->last()`).
        return Note::query()->whereIn('id', $ids)
            ->with(['viabilities' => fn ($q) => $q->orderBy('id')])
            ->with(self::RELATIONS)
            ->get()
            ->mapWithKeys(fn (Note $note) => [$note->id => $this->locate($note, $returns->get($note->id) ?? collect())])
            ->all();
    }

    /**
     * Localização de uma nota já com as relações de `RELATIONS` carregadas.
     *
     * @param Collection<int, InternalReturnView> $returns RIs abertos da nota, do mais novo para o mais antigo
     */
    private function locate(Note $note, Collection $returns): array
    {
        try {
            $status = $this->builder->build($note);
        } catch (Throwable) {
            return self::make('—', null, 'muted', 'ri-question-line', 'Não foi possível ler a posição desta obra');
        }

        $position = (string) ($status['position'] ?? '');
        $local    = (string) ($status['local'] ?? '');
        $who      = $status['responsible'] ?? null;

        // Contratada (última viabilidade contratada, a mesma regra da situação "Contratada"): a obra está disponível para a
        // programação da Construção, mesmo com a viabilidade ainda aberta. Quando existir o módulo de Programação, localizar por ele.
        // Sempre a última viabilidade: numa recontratação, a nova é a que vale.
        $last  = $note->viabilities?->sortBy('id')->last();
        $hired = $last?->hired ? $last : null;

        if ($hired) {
            return self::make(
                'Construção',
                'Disponível para a programação',
                'teal',
                'ri-calendar-schedule-line',
                trim('Contratada' . ($hired->company?->name ? ' com ' . $hired->company->name : '') . ($hired->hired_at ? ' em ' . $hired->hired_at->format('d/m/Y') : '') . ': disponível para a programação da Construção'),
            );
        }

        if (str_starts_with($position, 'RI ')) {
            $ri     = $this->openReturn($note, $local, $returns);
            $target = $ri?->destinationName;
            $who    = $ri?->executorName ?? $who;
            $reason = $ri?->subcategory ?? $ri?->category;

            return self::make(
                $target ? 'RI ' . $target : 'RI',
                'Pedido pela ' . $this->origin($local),
                'amber',
                'ri-arrow-go-back-line',
                trim('Retorno interno aberto' . ($reason ? ' (' . $reason . ')' : '') . ($who ? ', com ' . $who : ', aguardando atribuição')
                    . ($ri?->dueAt ? ', prazo ' . $ri->dueAt->format('d/m/Y') : '')),
            );
        }

        return match (true) {
            $position === 'PILHA PROGRAMADORES'                                                                            => self::make('Validação de Projetos', 'Aguardando validação', 'muted', 'ri-inbox-line', 'Na fila da Validação de Projetos: nenhum programador assumiu'),
            $position === 'PROGRAMADOR' && in_array($local, ['EM ANALISE PELO PROGRAMADOR', 'RETORNADO RI ANALISE'], true) => self::make(
                'Validação de Projetos',
                'Em validação',
                'secondary',
                'ri-file-search-line',
                ($local === 'RETORNADO RI ANALISE' ? 'RI da validação concluído: voltou para o programador' : 'Programador validando') . ($who ? ' (' . $who . ')' : ''),
            ),
            $position === 'PROGRAMADOR'    => self::make('Construção', 'Retorno da empreiteira', 'blue', 'ri-tools-line', 'A empreiteira devolveu a viabilidade: o programador da Construção trata' . ($who ? ' (' . $who . ')' : '')),
            $position === 'EMPREITEIRA'    => self::make('Empreiteira', $who ?: 'Em viabilidade', 'blue', 'ri-hammer-line', 'Viabilidade com a empreiteira'),
            $position === 'CONTRATANTE'    => self::make('Contratação', 'Aguardando contratar', 'teal', 'ri-briefcase-4-line', self::hiringHint($local)),
            $position === 'CONTRATADO'     => self::make('Contratada', $who, 'green', 'ri-checkbox-circle-line', 'Contratação finalizada'),
            $position === 'INCONSISTÊNCIA' => self::make('Inconsistência', null, 'red', 'ri-error-warning-line', mb_strtolower($local) ?: 'Situação inconsistente entre o SAP e o SICODE'),
            default                        => self::make($position !== '' ? mb_convert_case(mb_strtolower($position), MB_CASE_TITLE) : '—', null, 'muted', 'ri-question-line', $local ?: 'Posição sem tradução na tela'),
        };
    }

    /** O RI com o destino que a regra apontou pelo `local`: o da espera da Contratação, ou o mais novo pedido por outra área. */
    private function openReturn(Note $note, string $local, Collection $returns): ?InternalReturnView
    {
        $open    = $returns->filter(fn (InternalReturnView $ri) => $ri->effectiveStatus->isWithDestination());
        $waiting = $local === 'RETORNO DA CONTRATANTE EM ESPERA' ? $note->waitings?->last()?->reclaim_id : null;

        return $waiting
            ? $open->first(fn (InternalReturnView $ri) => $ri->ref->id === (int) $waiting)
            : $open->first(fn (InternalReturnView $ri) => $ri->originKey !== HiringInternalReturnOrigin::KEY);
    }

    /** Quem pediu o RI. */
    private function origin(string $local): string
    {
        return match ($local) {
            'RETORNADO PELA VERIFICAÇÃO DE PROJETOS' => 'Validação de Projetos',
            'RETORNO DA CONTRATANTE EM ESPERA'       => 'Contratação',
            'RETORNO DA VIABILIDADE'                 => 'Construção (viabilidade)',
            default                                  => 'origem não identificada',
        };
    }

    private static function hiringHint(string $local): string
    {
        return match ($local) {
            'APROVADO PELO PROGRAMADOR'                           => 'Validada na Validação de Projetos: aguardando a contratante',
            'RETORNO DO EM ESPERA PARA CONTRATAÇÃO'               => 'RI da Contratação concluído: aguardando a contratante',
            'CONTRATAÇÃO PÓS VIABILIDADE'                         => 'Viabilidade aprovada pela empreiteira: aguardando a contratação',
            'CONTRATAÇÃO SEM NECESSIDADE DE APROVAÇÃO DE PROJETO' => 'Sem Validação de Projetos: na pilha da contratante',
            'INCONSISTENCIA DE CONTRATAÇÃO NO SAP'                => 'Contratada no SICODE, mas a operação 0010 não foi confirmada no SAP',
            default                                               => 'Com a contratante',
        };
    }

    private static function make(string $place, ?string $detail, string $tone, string $icon, string $hint): array
    {
        return compact('place', 'detail', 'tone', 'icon', 'hint');
    }
}
