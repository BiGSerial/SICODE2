<?php

namespace App\Http\Livewire\Config\System;

use App\Models\SystemSetting;
use App\Support\SicodeRules;
use Livewire\Component;

class AnalysisClosureRules extends Component
{
    public string $ruleset = 'es';

    public bool $environmentWithoutReason = false;

    /** Etapa de Validação de Projetos (SicodeRules::projectValidationEnabled): desligada, a obra vai direto para a Contratação. */
    public bool $projectValidationEnabled = true;

    public function mount(): void
    {
        $this->ruleset = SicodeRules::ruleset();
        $this->loadRules();
    }

    public function updatedRuleset(): void
    {
        $this->loadRules();
    }

    public function loadRules(): void
    {
        $this->projectValidationEnabled = $this->boolSetting(
            'project_validation.enabled',
            (bool) config("sicode.rules.{$this->ruleset}.project_validation.enabled", true)
        );

        $this->environmentWithoutReason = $this->boolSetting(
            'analysis.environment_without_reason',
            (bool) config("sicode.rules.{$this->ruleset}.analysis.environment_without_reason", false)
        );
    }

    public function save(): void
    {
        SystemSetting::setValue(
            $this->settingKey('project_validation.enabled'),
            $this->projectValidationEnabled ? 'true' : 'false'
        );

        SystemSetting::setValue(
            $this->settingKey('analysis.environment_without_reason'),
            $this->environmentWithoutReason ? 'true' : 'false'
        );

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Parâmetros salvos',
            'text'     => 'As regras de encerramento foram atualizadas.',
            'timer'    => 5000,
        ]);
    }

    public function resetToConfig(): void
    {
        foreach ([
            'project_validation.enabled',
            'analysis.environment_without_reason',
        ] as $key) {
            SystemSetting::setValue($this->settingKey($key), null);
        }

        $this->loadRules();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Parâmetros restaurados',
            'text'     => 'As regras voltaram a usar o fallback do arquivo de configuração.',
            'timer'    => 5000,
        ]);
    }

    protected function settingKey(string $key): string
    {
        return "sicode.rules.{$this->ruleset}.{$key}";
    }

    protected function boolSetting(string $key, bool $default): bool
    {
        $value = SystemSetting::getValue($this->settingKey($key));

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public function render()
    {
        return view('livewire.config.system.analysis-closure-rules');
    }
}
