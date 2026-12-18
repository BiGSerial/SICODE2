<?php

namespace App\Services\Admin\Company;

use App\Models\{Company, Contract, Employee};
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Regras de alteração do cadastro de empresas (Administração → Cadastros → Empresas), iguais às da planilha em massa
 * (CompanyBulkImporter): nada que ainda tenha usuário ligado sai do cadastro. docs/admin/EMPRESAS.md
 */
final class CompanyAdminService
{
    /** Desativa (soft delete). Endereços, centros e contratos ficam guardados: reativar devolve a empresa inteira. */
    public function deactivate(Company $company): void
    {
        $users = $company->toUsers()->count();

        if ($users > 0) {
            throw CompanyAdminException::of(ErrorCode::CompanyHasUsers, "{$company->name} tem " . ($users === 1 ? '1 usuário com acesso' : "{$users} usuários com acesso") . '. Transfira ou remova os usuários antes de desativar.');
        }

        $units = Company::query()->where('parent_id', $company->id)->count();

        if ($units > 0) {
            throw CompanyAdminException::of(ErrorCode::CompanyHasUnits, "{$company->name} tem " . ($units === 1 ? '1 unidade ativa' : "{$units} unidades ativas") . '. Desative ou desassocie as unidades antes.');
        }

        $company->delete();
    }

    public function reactivate(Company $company): void
    {
        $company->restore();
    }

    /**
     * Cria ou altera um contrato da empresa, com as atividades liberadas.
     *
     * @param array{number: string, date_end: string, service: bool, construction: bool} $data
     * @param array<int, int|string>                                                     $services ids das atividades liberadas
     * @param array<int|string, bool>                                                    $dispatch id da atividade => pode despachar
     */
    public function saveContract(Company $company, ?int $contractId, array $data, array $services, array $dispatch): Contract
    {
        $number = trim($data['number']);

        $taken = $company->contracts()
            ->when($contractId, fn ($q) => $q->where('id', '!=', $contractId))
            ->pluck('number')
            ->contains(fn ($other) => CompanyBulkSchema::norm((string) $other) === CompanyBulkSchema::norm($number));

        if ($taken) {
            throw CompanyAdminException::of(ErrorCode::ContractNumberTaken, "{$company->name} já tem um contrato com o número {$number}.");
        }

        $contract = $contractId ? $this->contractOf($company, $contractId) : new Contract(['company_id' => $company->id]);

        return DB::transaction(function () use ($contract, $data, $number, $services, $dispatch) {
            $contract->fill(['number' => $number] + $data)->save();

            $contract->services()->sync(collect($services)->mapWithKeys(fn ($id) => [(int) $id => [
                'posts'    => false,
                'qtd'      => 0,
                'days'     => 0,
                'dispatch' => (bool) ($dispatch[$id] ?? false),
            ]])->all());

            return $contract;
        });
    }

    /** Remove um contrato em definitivo; com usuário ligado a ele, recusa. */
    public function removeContract(Company $company, int $contractId): void
    {
        $contract = $this->contractOf($company, $contractId);
        $linked   = Employee::query()->where('contract_id', $contract->id)->count();

        if ($linked > 0) {
            throw CompanyAdminException::of(ErrorCode::ContractHasUsers, "O contrato {$contract->number} está ligado a " . ($linked === 1 ? '1 usuário' : "{$linked} usuários") . '. Troque o contrato deles antes de remover.');
        }

        DB::transaction(function () use ($contract) {
            $contract->services()->detach();
            $contract->delete();
        });
    }

    private function contractOf(Company $company, int $contractId): Contract
    {
        return $company->contracts()->whereKey($contractId)->first()
            ?? throw CompanyAdminException::of(ErrorCode::CompanyItemNotFound, 'Este contrato não é desta empresa ou já foi removido.');
    }
}
