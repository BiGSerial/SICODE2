<?php

namespace App\Http\Livewire\Partner\Show;

use App\Http\Livewire\Partner\Concerns\AuthorizesPartnerAccess;
use App\Models\WorkReport;
use App\Services\WorkReports\PartnerD5Pending;
use Livewire\Component;

/**
 * Obras informadas (portal da parceira): ao clicar no selo da D5, a linha do tempo do fiscal com as conclusões.
 * Só as fiscalizações associadas àquela D5 (`PartnerD5Pending::timeline`). Escopo da empresa como no "Detalhes".
 */
class D5Timeline extends Component
{
    use AuthorizesPartnerAccess;

    public ?int $workReportId = null;

    protected $listeners = ['openD5Timeline' => 'open'];

    public function open(int $workReportId): void
    {
        $this->authorizePartnerAccess('conclusion_reports.list');

        $query = WorkReport::query()->whereKey($workReportId);
        $this->applyPartnerCompanyScope($query);
        $this->applyPartnerBranchScopeToNoteRelation($query);

        $this->workReportId = $query->value('id');
    }

    public function close(): void
    {
        $this->workReportId = null;
    }

    public function render()
    {
        $report = $this->workReportId ? WorkReport::with(['Note:id,note', 'FiveNote', 'Note.FiveNote'])->find($this->workReportId) : null;
        $five   = $report ? PartnerD5Pending::for($report) : null;

        return view('livewire.partner.show.d5-timeline', [
            'report'   => $report,
            'five'     => $five,
            'state'    => PartnerD5Pending::state($five),
            'timeline' => $five ? PartnerD5Pending::timeline($five) : collect(),
        ]);
    }
}
