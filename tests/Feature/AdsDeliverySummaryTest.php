<?php

namespace Tests\Feature;

use App\Models\{Adsform, File, WorkReport};
use App\Services\Ads\AdsDeliverySummary;
use Carbon\Carbon;
use Tests\TestCase;

// Visualização do informe final: situação da ADS (limite, tácita, entrega da parceira) e bloqueio do download da tácita.

class AdsDeliverySummaryTest extends TestCase
{
    public function test_normal_ads_delivered_by_the_due_date_is_on_time_and_downloadable(): void
    {
        $ads = $this->summary(['tacit' => false, 'created_at' => '2026-11-12 16:00:00'], adsDueAt: '2026-11-12 23:59:59');

        $this->assertFalse($ads['tacit']);
        $this->assertSame('2026-11-12', $ads['deliveredAt']->toDateString());
        $this->assertSame('2026-11-12', $ads['dueAt']->toDateString());
        $this->assertSame(['Entregue no prazo', 'green'], [$ads['delivery'], $ads['deliveryTone']]);
        $this->assertFalse($ads['filesBlocked']);
    }

    public function test_normal_ads_delivered_after_the_due_date_is_late(): void
    {
        $ads = $this->summary(['tacit' => false, 'created_at' => '2026-11-13 08:00:00'], adsDueAt: '2026-11-12 23:59:59');

        $this->assertSame(['Entregue em atraso', 'red'], [$ads['delivery'], $ads['deliveryTone']]);
    }

    public function test_tacit_ads_shows_when_it_expired_and_when_the_partner_delivered_with_download_blocked(): void
    {
        $ads = $this->summary(['tacit' => true, 'tacit_due_at' => '2026-11-10 23:59:59', 'tacit_delivered_at' => '2026-11-14 09:30:00', 'created_at' => '2026-11-11 01:00:00']);

        $this->assertTrue($ads['tacit']);
        $this->assertSame('2026-11-10', $ads['tacitAt']->toDateString());
        // A entrega da tácita é a data em que a parceira enviou, não a criação do registro tácito.
        $this->assertSame('2026-11-14 09:30', $ads['deliveredAt']->format('Y-m-d H:i'));
        $this->assertTrue($ads['filesBlocked']);

        $superadm = $this->summary(['tacit' => true, 'tacit_due_at' => '2026-11-10 23:59:59'], canDownloadTacit: true);
        $this->assertFalse($superadm['filesBlocked']);
        $this->assertNull($superadm['deliveredAt']);
        $this->assertSame('Venceu sem entrega', $superadm['delivery']);
    }

    public function test_report_without_ads_keeps_the_due_date(): void
    {
        $report = (new WorkReport())->forceFill(['id' => 1, 'ads_due_at' => '2026-11-20 23:59:59']);
        $report->setRelation('Adsform', null);

        $ads = AdsDeliverySummary::for($report);

        $this->assertFalse($ads['exists']);
        $this->assertSame('2026-11-20', $ads['dueAt']->toDateString());
        $this->assertTrue($ads['files']->isEmpty());
    }

    public function test_modal_view_has_the_ads_card_and_the_file_lock(): void
    {
        $view  = file_get_contents(resource_path('views/livewire/partner/show/show-work-form.blade.php'));
        $files = file_get_contents(resource_path('views/components/inform/files.blade.php'));
        $ops   = file_get_contents(resource_path('views/components/ops/files.blade.php'));

        $this->assertStringContainsString('title="ADS"', $view);
        $this->assertStringContainsString(':blocked="$blockedIds"', $view);
        // O bloqueio vira `locked` no padrão de arquivos (<x-ops.files>), que mostra o cadeado no lugar do download.
        $this->assertStringContainsString('isset($blocked[$file->id])', $files);
        $this->assertStringContainsString('ri-lock-line', $ops);
        $this->assertStringNotContainsString('<style', $view);
    }

    private function summary(array $attributes, ?string $adsDueAt = null, bool $canDownloadTacit = false): array
    {
        $form = (new Adsform())->forceFill($attributes);
        $form->setRelation('Files', collect([(new File())->forceFill(['id' => 5, 'file_name' => 'ads', 'ext' => 'pdf'])]));

        $report = (new WorkReport())->forceFill(['id' => 1, 'ads_due_at' => $adsDueAt ? Carbon::parse($adsDueAt) : null]);
        $report->setRelation('Adsform', $form);

        return AdsDeliverySummary::for($report, $canDownloadTacit);
    }
}
