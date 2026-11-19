<?php

namespace Tests\Feature;

use App\Http\Livewire\Services\Supervision\Main as SupervisionMain;
use App\Models\{Note, Order, Partial, Production, WorkReport, WorkReportFlowProduction};
use App\Services\Accompany\PublicationAccompanyRowPresenter;
use Tests\TestCase;

// Acompanhamentos com informe (Fiscalização, Publicação): a coluna Ordens e o duplo clique são do informe da linha, não de outro informe da nota.

class AccompanyInformeOrdersTest extends TestCase
{
    public function test_supervision_partial_row_shows_only_the_partial_orders_and_opens_the_partial(): void
    {
        $partial = (new Partial())->forceFill(['id' => 285])->setRelation('orders', collect([$this->order('180000004637')]));
        $row     = $this->supervisionRow(partial: true, partialInform: $partial);

        $this->assertSame(['180000004637'], $row['orders']);
        $this->assertSame(['component' => 'partner.show.show-partial-info', 'id' => 285], $row['dblclick']);
    }

    public function test_partial_stamp_shows_the_partial_scope(): void
    {
        $partial = (new Partial())->forceFill(['id' => 285, 'scope' => 'network'])->setRelation('orders', collect());
        $row     = $this->supervisionRow(partial: true, partialInform: $partial);

        $this->assertSame([['label' => 'Rede', 'tone' => 'blue', 'hint' => 'Escopo da parcial: Rede']], $row['scopes']);

        $html = \Illuminate\Support\Facades\Blade::render('<x-ops.informe-tag compact :id="285" partial :scopes="$scopes" />', ['scopes' => $row['scopes']]);

        $this->assertStringContainsString('is-partial', $html);
        $this->assertStringContainsString('is-network', $html);
        $this->assertSame('Geral', (new Partial())->scopeTags()[0]['label']);
    }

    public function test_files_show_the_standardized_name_not_the_original_upload_name(): void
    {
        $file = (new \App\Models\File())->forceFill(['file_name' => 'ADS_IPARC_17355954_CONNECTION_N001', 'original_name' => '17355954 - INVENTARIO DCMI PARCIAL.pdf', 'ext' => 'pdf']);

        $this->assertSame('ADS_IPARC_17355954_CONNECTION_N001.pdf', $file->display_name);
        $this->assertSame('17355954 - INVENTARIO DCMI PARCIAL.pdf', $file->stored_name);   // download/legado continuam com o original onde já usavam
        $this->assertStringContainsString('display_name', file_get_contents(resource_path('views/components/files/attachments.blade.php')));
    }

    public function test_supervision_final_row_shows_the_final_orders_and_opens_the_final(): void
    {
        $row = $this->supervisionRow(partial: false);

        $this->assertSame(['190000035206', '170000033421'], $row['orders']);
        $this->assertSame(['component' => 'partner.show.show-work-form', 'id' => 368], $row['dblclick']);
    }

    public function test_publication_uses_the_informe_of_the_publication_dispatch(): void
    {
        $linked = (new WorkReport())->forceFill(['id' => 10]);
        $latest = (new WorkReport())->forceFill(['id' => 20]);

        $note = new Note();
        $note->setRelation('WorkForm', $latest);

        $production = new Production();
        $production->setRelation('Note', $note);
        $production->setRelation('WorkReportFlowProductions', collect([
            (new WorkReportFlowProduction())->forceFill(['id' => 1, 'stage' => WorkReportFlowProduction::STAGE_PUBLICATION])->setRelation('WorkReport', $linked),
        ]));

        $this->assertSame(10, PublicationAccompanyRowPresenter::workReport($production)->id);

        // Sem vínculo do despacho (produção antiga): o informe atual da nota.
        $production->setRelation('WorkReportFlowProductions', collect());
        $this->assertSame(20, PublicationAccompanyRowPresenter::workReport($production)->id);
    }

    public function test_partial_view_lists_only_the_orders_of_that_partial(): void
    {
        $note = (new Note())->forceFill(['id' => 1, 'note' => '17355954']);
        $note->setRelation('Orders', collect([$this->order('190000035206'), $this->order('180000004637')]));

        $partial = (new Partial())->forceFill(['id' => 285, 'allow' => true, 'supervision' => false, 'payment' => false, 'deny' => false]);
        $partial->setRelation('Note', $note);
        $partial->setRelation('Orders', collect([$this->order('180000004637')]));

        $component       = new \App\Http\Livewire\Partner\Show\ShowPartialInfo();
        $component->form = $partial;

        $this->assertSame(['180000004637'], $component->render()->getData()['orders']->all());
        $this->assertStringContainsString('#{{ $form->id }}', file_get_contents(resource_path('views/livewire/partner/show/show-partial-info.blade.php')));
    }

    private function supervisionRow(bool $partial, ?Partial $partialInform = null): array
    {
        $final = (new WorkReport())->forceFill(['id' => 368, 'rejected' => false, 'selected_final_scopes' => null]);
        $final->setRelation('Orders', collect([$this->order('190000035206'), $this->order('170000033421')]));
        $final->setRelation('Adsform', null);

        $note = (new Note())->forceFill(['id' => 1, 'note' => '17355954']);
        $note->setRelation('WorkForm', $final);
        $note->setRelation('Adsform', null);
        $note->setRelation('OldAds', collect());
        $note->setRelation('Files', collect());
        $note->setRelation('Partials', collect($partialInform ? [$partialInform] : []));

        $production = (new Production())->forceFill(['id' => 7, 'note_id' => 1, 'status' => 2, 'partial' => $partial, 'dfive' => false, 'completed' => false, 'block' => false, 'block_wpa' => false]);
        $production->setRelation('Note', $note);
        $production->setRelation('Wpas', collect());
        $production->setRelation('measurementContext', null);
        $production->setRelation('fiveNotes', collect());
        $production->setRelation('WorkReportFlowProductions', collect());
        $production->setRelation('partialInforms', collect($partialInform ? [$partialInform] : []));

        $method = new \ReflectionMethod(SupervisionMain::class, 'presentRow');
        $method->setAccessible(true);

        return $method->invoke(new SupervisionMain(), $production);
    }

    private function order(string $number): Order
    {
        return (new Order())->forceFill(['ordem' => $number]);
    }
}
