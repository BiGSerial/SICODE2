<?php

namespace App\Exports\Admin\Company;

use App\Models\{Company, Contract};
use App\Support\Ops\{ContractTerm, DateLabel};
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\{FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle};
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Excel de Empresas: uma linha por contrato (empresa sem contrato sai numa linha só, com as colunas do contrato vazias). */
class CompanyListExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /** @param Collection<int, Company> $companies */
    public function __construct(private readonly Collection $companies)
    {
    }

    public function title(): string
    {
        return 'Empresas';
    }

    public function headings(): array
    {
        return ['Empresa', 'Unidade de', 'Situação', 'E-mail', 'Telefone', 'Município', 'UF', 'Usuários', 'Contrato', 'Validade', 'Dias para vencer', 'Vigência', 'Tipo', 'Atividades liberadas', 'Atividades com despacho'];
    }

    public function array(): array
    {
        return $this->companies->flatMap(function (Company $company) {
            $address = $company->Address->first();
            $base    = [$company->name, $company->parent?->name, $company->trashed() ? 'Inativa' : 'Ativa', $company->email, $company->telephone, $address?->city, $address?->uf, (int) $company->to_users_count];

            return $company->contracts->isEmpty()
                ? [array_merge($base, [null, null, null, ContractTerm::LABELS[ContractTerm::NONE], null, null, null])]
                : $company->contracts->sortByDesc('date_end')->map(fn (Contract $c) => array_merge($base, $this->contract($c)))->values()->all();
        })->all();
    }

    private function contract(Contract $contract): array
    {
        $end  = $contract->date_end ? Carbon::parse($contract->date_end) : null;
        $days = DateLabel::daysUntil($end);
        $term = match (true) {
            $days === null                   => ContractTerm::VALID,
            $days < 0                        => ContractTerm::EXPIRED,
            $days <= ContractTerm::SOON_DAYS => ContractTerm::SOON,
            default                          => ContractTerm::VALID,
        };

        return [
            $contract->number,
            $end?->format('d/m/Y'),
            $days,
            ContractTerm::LABELS[$term],
            implode(', ', array_filter([$contract->service ? 'Serviços' : null, $contract->construction ? 'Construção' : null])),
            $contract->services->pluck('service')->implode(', '),
            $contract->services->filter(fn ($s) => $s->pivot->dispatch)->pluck('service')->implode(', '),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
        ]];
    }
}
