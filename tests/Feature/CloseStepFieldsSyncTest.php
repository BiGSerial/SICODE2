<?php

// Encerramento da Medição e da Fiscalização: as etapas que liberam o ENCERRAR são calculadas no servidor. Campo conferido por uma
// etapa não pode ser `wire:model.defer`: o valor só iria ao servidor na próxima ação e o botão ficava travado com o campo preenchido
// (caso real: número da D5 digitado por último na Medição).

it('os campos conferidos pelas etapas de encerramento vão ao servidor ao serem preenchidos', function (string $view, array $fields) {
    $blade = file_get_contents(resource_path("views/livewire/services/{$view}.blade.php"));

    foreach ($fields as $field) {
        // Livewire 3: sem modificador o wire:model é o antigo .defer; "vai ao servidor ao preencher" é .live(.debounce)/.lazy/.blur.
        expect($blade)->not->toContain('wire:model="' . $field . '"', "{$view}: {$field} ainda é defer")
            ->and($blade)->toMatch('/wire:model\.(live(\.debounce\.\d+ms)?|lazy|blur)="' . preg_quote($field, '/') . '"/');
    }
})->with([
    'Medição' => ['payment/forms/jobform', ['five.note_d5', 'five.company_id', 'd5Fiscal', 'newD5.note_d5', 'newD5.company_id', 'newD5.reason', 'newD5.codify', 'newD5.loc_install']],
    'Fiscalização' => ['supervision/forms/jobform', ['return.reason', 'return.codify', 'return.loc_install', 'return.description']],
]);
