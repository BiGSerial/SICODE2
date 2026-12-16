<?php

namespace Tests\Unit;

use App\Support\SicodeRules;
use Tests\TestCase;

class SicodeRulesAnalysisClosureTest extends TestCase
{
    public function test_es_analysis_keeps_status_21_and_environment_reason(): void
    {
        config(['sicode.ruleset' => 'es']);

        $this->assertFalse(SicodeRules::analysisEnvironmentWithoutReason());
        $this->assertArrayHasKey('ENVIADO PARA O STATUS 21', SicodeRules::analysisConclusionDefaults());
        $this->assertArrayHasKey('ENVIADO PARA O STATUS 21', SicodeRules::analysisConclusionDefaults());
        $this->assertArrayNotHasKey('ENVIADO PARA O STATUS 3', SicodeRules::analysisConclusionDefaults());
    }

    public function test_sp_analysis_replaces_status_21_with_status_3_and_4(): void
    {
        config(['sicode.ruleset' => 'sp']);

        $this->assertTrue(SicodeRules::analysisEnvironmentWithoutReason());
        $this->assertArrayNotHasKey('ENVIADO PARA O STATUS 21', SicodeRules::analysisConclusionDefaults());
        $this->assertArrayHasKey('ENVIADO PARA O STATUS 3', SicodeRules::analysisConclusionDefaults());
        $this->assertArrayHasKey('ENVIADO PARA O STATUS 4', SicodeRules::analysisConclusionDefaults());
        $this->assertArrayNotHasKey('ENVIADO PARA O STATUS 21', SicodeRules::analysisConclusionDefaults());
    }

    public function test_sp_pre_analysis_allows_status_3_and_4_without_status_21(): void
    {
        config(['sicode.ruleset' => 'sp']);

        $this->assertArrayNotHasKey('ENVIADO PARA O STATUS 21', SicodeRules::preAnalysisConclusionDefaults());
        $this->assertArrayHasKey('ENVIADO PARA O STATUS 3', SicodeRules::preAnalysisConclusionDefaults());
        $this->assertArrayHasKey('ENVIADO PARA O STATUS 4', SicodeRules::preAnalysisConclusionDefaults());
        $this->assertArrayNotHasKey('ENVIADO PARA O STATUS 21', SicodeRules::preAnalysisConclusionDefaults());
    }
}
