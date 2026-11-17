<?php

use Illuminate\Http\Request;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

// QA e SP rodam em subpasta (/es_qa, /sp). O Livewire 4 monta a URL do script e do endpoint com url(), que já leva a
// subpasta da requisição; por isso o AppServiceProvider não fixa mais `livewire.asset_url` (no v4 o caminho virou
// /livewire-{hash}/..., e um caminho fixo /livewire/livewire.js daria 404).
it('script e endpoint do Livewire levam a subpasta e o prefixo /livewire-{hash}', function () {
    $request = Request::create('http://sicode.test/es_qa/', 'GET', server: [
        'SCRIPT_NAME'     => '/es_qa/index.php',
        'SCRIPT_FILENAME' => public_path('index.php'),
    ]);
    app()->instance('request', $request);
    url()->setRequest($request);

    $html = FrontendAssets::js([]);

    expect(config('livewire.asset_url'))->toBeNull()
        ->and($html)->toMatch('#src="http://sicode\.test/es_qa/(livewire-[0-9a-f]{8}/livewire(\.min)?\.js|vendor/livewire/)#')
        ->and($html)->toMatch('#data-update-uri="http://sicode\.test/es_qa/livewire-[0-9a-f]{8}/update"#');
})->group('upgrade');
