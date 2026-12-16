<?php

namespace App\Services\Hiring;

use App\Enum\InternalReturnStatus;
use App\Models\{Note, Viability, ViabilityApproval};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\{InternalReturnMessageView, InternalReturnView};
use Carbon\{CarbonImmutable, CarbonInterface};

/**
 * Linha do tempo da obra na Contratação, do mais antigo para o mais novo: Validação de Projetos, retornos internos (pedido,
 * atualizações do pedido, entrega, devolução e encerramento) e viabilidades, inclusive as recontratações. Só leitura: o RI vem do
 * módulo (`InternalReturnQuery`) e as datas, das tabelas de cada etapa. Etapa sem data gravada não aparece.
 */
class HiringTimeline
{
    private const MESSAGES = [
        'complement' => ['Pedido atualizado', 'amber', 'ri-edit-2-line'],
        'delivery'   => ['Entregue', 'teal', 'ri-inbox-archive-line'],
        'return'     => ['Devolvido para correção', 'red', 'ri-arrow-go-back-line'],
    ];

    public function __construct(private readonly InternalReturnQuery $returns)
    {
    }

    /**
     * @param bool $withReturnTexts false = só as etapas do RI, sem o que foi escrito nele (usuário contratado ou da parceira)
     *
     * @return list<array{at: CarbonImmutable, title: string, who: ?string, text: ?string, tone: string, icon: string}>
     */
    public function forNote(Note $note, bool $withReturnTexts = true): array
    {
        $steps = [
            ...ViabilityApproval::where('note_id', $note->id)->with('User')->get()->flatMap(fn (ViabilityApproval $a) => $this->approval($a)),
            ...$this->returns->forNotes([(int) $note->id], onlyOpen: false)->get($note->id, collect())->flatMap(fn (InternalReturnView $ri) => $this->internalReturn($ri, $withReturnTexts)),
            ...Viability::where('note_id', $note->id)->with('User', 'Company')->orderBy('id')->get()->flatMap(fn (Viability $v) => $this->viability($v)),
        ];

        // Empate de data: vale a ordem do processo (a mesma em que foram montadas).
        return collect($steps)->filter(fn (array $step) => $step['at'] !== null)->sortBy(fn (array $step) => $step['at']->getTimestamp())->values()->all();
    }

    private function approval(ViabilityApproval $approval): array
    {
        return [
            self::step($approval->created_at, 'Enviada para a Validação de Projetos', null, null, 'secondary', 'ri-file-search-line'),
            self::step(
                $approval->approved ? $approval->approved_at : null,
                $approval->tacit ? 'Projeto aprovado por prazo (tácito)' : 'Projeto aprovado',
                $approval->tacit ? null : $approval->User?->name,
                null,
                'green',
                'ri-checkbox-circle-line',
            ),
        ];
    }

    private function internalReturn(InternalReturnView $ri, bool $withTexts): array
    {
        $name = 'RI ' . ($ri->destinationName ?: 'sem atividade');
        $by   = collect([$ri->originLabel, $ri->categoryLabel()])->filter()->implode(' · ');

        // RI de antes do módulo: o pedido é o primeiro comentário, e a entrega vem da data de conclusão.
        $conversation = $this->returns->conversation($ri->ref)->filter(fn (InternalReturnMessageView $m) => $m->fromThisReturn);
        $first        = $ri->isLegacy() ? $conversation->firstWhere('kind', 'legacy') : null;
        $request      = $ri->requestMessage ?? $first?->message;
        $messages     = $conversation->filter(fn (InternalReturnMessageView $m) => isset(self::MESSAGES[$m->kind]));

        $steps = [self::step($ri->createdAt, $name . ': pedido', $ri->requesterName ?? $first?->authorName, collect([$by, $withTexts ? $request : null])->filter()->implode(': '), 'amber', 'ri-arrow-go-back-line')];

        foreach ($messages as $message) {
            [$title, $tone, $icon] = self::MESSAGES[$message->kind];
            $steps[]               = self::step($message->createdAt, $name . ': ' . mb_strtolower($title), $message->authorName, $withTexts ? $message->message : null, $tone, $icon);
        }

        if (!$messages->contains('kind', 'delivery')) {
            $steps[] = self::step($ri->deliveredAt, $name . ': entregue', $ri->executorName, null, 'teal', 'ri-inbox-archive-line');
        }

        $steps[] = match ($ri->effectiveStatus) {
            InternalReturnStatus::CANCELLED => self::step($ri->closedAt, $name . ': cancelado', null, $withTexts ? $ri->cancelReason : null, 'muted', 'ri-close-circle-line'),
            default                         => $ri->isLegacy() ? self::step(null) : self::step($ri->closedAt, $name . ': encerrado', null, null, 'green', 'ri-check-double-line'),
        };

        return $steps;
    }

    private function viability(Viability $viability): array
    {
        $company = $viability->Company?->name;
        $result  = $viability->rejected ? ['Viabilidade reprovada', 'red', 'ri-close-circle-line'] : ['Viabilidade concluída', 'green', 'ri-checkbox-circle-line'];

        return [
            self::step($viability->sended_at ?? $viability->created_at, $viability->rehired ? 'Recontratação: enviada para a viabilidade' : 'Enviada para a viabilidade', $viability->User?->name, $company, 'blue', 'ri-survey-line'),
            self::step($viability->hired ? $viability->hired_at : null, $viability->rehired ? 'Recontratada' : 'Contratada', null, $company, 'green', 'ri-briefcase-4-line'),
            self::step($viability->returned_at, 'Empreiteira respondeu a viabilidade', null, $company, 'blue', 'ri-reply-line'),
            self::step(
                $viability->completed ? $viability->completed_at : null,
                $result[0],
                null,
                $viability->tacit ? 'Por prazo (tácito), sem resposta da empreiteira' : null,
                $result[1],
                $result[2],
            ),
        ];
    }

    private static function step(?CarbonInterface $at, string $title = '', ?string $who = null, ?string $text = null, string $tone = 'muted', string $icon = ''): array
    {
        return ['at' => $at ? CarbonImmutable::instance($at) : null, 'title' => $title, 'who' => $who, 'text' => filled($text) ? trim($text) : null, 'tone' => $tone, 'icon' => $icon];
    }
}
