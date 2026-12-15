<?php

namespace Tests\Feature;

use App\Models\{ActivityConclusion, ConclusionList, SystemSetting};
use App\Support\SicodeRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SicodeRulesDatabaseOverrideTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_da_regiao_e_a_semente_do_cadastro_e_a_tela_le_o_cadastro(): void
    {
        config(['sicode.ruleset' => 'sp']);

        // O que estava editado em Configurações vira a semente (a migration lê daqui).
        SystemSetting::setValue('sicode.rules.sp.analysis.conclusions', json_encode(['CUSTOM STATUS' => 'CUSTOM STATUS']));
        $this->assertSame(['CUSTOM STATUS' => 'CUSTOM STATUS'], SicodeRules::analysisConclusionDefaults());

        // Depois de semeado, vale o cadastro.
        $list = ConclusionList::query()->where('slug', 'analises')->firstOrFail();
        ActivityConclusion::query()->where('conclusion_list_id', $list->id)->delete();
        ActivityConclusion::query()->create(['conclusion_list_id' => $list->id, 'name' => '12 - Nova conclusão', 'active' => true, 'display_order' => 1]);

        $this->assertSame(['NOVA CONCLUSÃO' => '12 - Nova conclusão'], SicodeRules::analysisConclusionOptions());
        $this->assertTrue(SicodeRules::isValidAnalysisConclusion('NOVA CONCLUSÃO'));
        $this->assertFalse(SicodeRules::isValidAnalysisConclusion('CUSTOM STATUS'));
    }

    public function test_database_override_controls_environment_reason_rule(): void
    {
        config(['sicode.ruleset' => 'es']);

        $this->assertFalse(SicodeRules::analysisEnvironmentWithoutReason());

        SystemSetting::setValue('sicode.rules.es.analysis.environment_without_reason', 'true');

        $this->assertTrue(SicodeRules::analysisEnvironmentWithoutReason());
    }
}
