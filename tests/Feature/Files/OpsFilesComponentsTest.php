<?php

use App\Support\Files\FileItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

// Padrão de arquivos (docs/PADRAO_TELAS.md §9): <x-ops.files> e <x-ops.dropzone>.

it('imagem vira miniatura que abre o carrossel; PDF ganha miniatura da 1ª página; o resto vai para a lista', function () {
    $html = Blade::render('<x-ops.files :files="$files" gallery="g1" />', ['files' => [
        ['name' => 'Foto da obra.jpg', 'preview' => '/v/1', 'thumb' => '/t/1', 'download' => '/d/1', 'size' => 2048],
        ['name' => 'Carta.pdf', 'preview' => '/v/2', 'download' => '/d/2'],
        ['name' => 'Planilha.xlsx', 'download' => '/d/3', 'size' => 3 * 1024 * 1024],
    ]]);

    expect($html)
        ->toContain('data-ops-gallery="g1"')->toContain('data-src="/v/1"')->toContain('src="/t/1"')
        ->toContain('data-ops-pdf-thumb="/v/2"')
        ->toContain('ops-files-list')->toContain('Planilha.xlsx')->toContain('3,0 MB')->toContain('ri-file-excel-2-line')
        ->not->toContain('carousel');
});

it('arquivo bloqueado mostra o cadeado e não tem visualização nem download', function () {
    $html = Blade::render('<x-ops.files :files="$files" />', ['files' => [
        ['name' => 'ADS.pdf', 'locked' => true, 'lockedReason' => 'ADS tácita'],
    ]]);

    expect($html)->toContain('ri-lock-line')->toContain('title="ADS tácita"')->not->toContain('data-ops-pdf-thumb')->not->toContain('href=');
});

it('remover antes de salvar troca {key} pela chave do arquivo; download pelo componente usa o id', function () {
    $html = Blade::render('<x-ops.files :files="$files" remove="removeUpload(\'anexos\', \'{key}\')" download-action="baixar" />', ['files' => [
        ['key' => 'tmp-abc', 'name' => 'Laudo.docx', 'id' => 7],
    ]]);

    expect($html)->toContain('wire:click="removeUpload(&#039;anexos&#039;, &#039;tmp-abc&#039;)"')->toContain('wire:click="baixar(7)"');
});

it('o FileItem do upload temporário usa o nome do temporário como chave (é o que o removeUpload pede)', function () {
    Storage::fake('tmp-for-tests');
    config(['livewire.temporary_file_upload.disk' => 'tmp-for-tests']);

    // Como o Livewire grava o temporário (4.4.13+): `<hash>-meta<nome original em base64>-.bin`; nome e extensão saem do meta.
    $fake   = UploadedFile::fake()->create('relatorio.pdf', 10, 'application/pdf');
    $upload = TemporaryUploadedFile::createFromLivewire(
        basename(Storage::disk('tmp-for-tests')->putFileAs('livewire-tmp', $fake, TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($fake)))
    );
    $item = FileItem::of($upload);

    expect($item->key)->toBe($upload->getFilename())->and($item->ext)->toBe('pdf')->and($item->hasThumb())->toBeFalse();
});

it('o dropzone tem área de arrastar, barra de envio e lista o que subiu com Remover', function () {
    Storage::fake('tmp-for-tests');
    config(['livewire.temporary_file_upload.disk' => 'tmp-for-tests']);

    $upload = TemporaryUploadedFile::createFromLivewire(
        basename(Storage::disk('tmp-for-tests')->putFile('livewire-tmp', UploadedFile::fake()->create('carta.pdf', 10, 'application/pdf')))
    );
    view()->share('errors', new Illuminate\Support\ViewErrorBag());

    $empty = Blade::render('<x-ops.dropzone model="carta" accept=".pdf" hint="PDF até 20 MB" />');
    $full  = Blade::render('<x-ops.dropzone model="carta" :files="$f" accept=".pdf" />', ['f' => $upload]);

    expect($empty)->toContain('opsDropzone(')->toContain('type="file"')->toContain('x-on:drop.prevent')->toContain('ops-dropzone-bar')
        ->toContain('Arraste o arquivo aqui')->toContain('PDF até 20 MB')->not->toContain('ops-files')
        ->and($full)->toContain('Trocar o arquivo')->toContain('ops-files')->toContain('removeUpload(&#039;carta&#039;, &#039;' . $upload->getFilename() . '&#039;)');
});

it('marca arquivos (select), ações extras com {id} e selo do arquivo; bloqueado fica sem caixa e sem download', function () {
    $html = Blade::render('<x-ops.files :files="$files" select="escolhidos" :actions="$actions" />', [
        'files' => [
            new FileItem(key: 'a', name: 'Foto.jpg', ext: 'jpg', preview: '/v/1', thumb: '/t/1', download: '/d/1', id: 11, tag: 'ADS TÁCITA'),
            new FileItem(key: 'b', name: 'Planilha.xlsx', ext: 'xlsx', download: '/d/2', locked: true, lockedReason: 'Bloqueado', id: 12),
        ],
        'actions' => [['icon' => 'ri-pencil-line', 'label' => 'Editar arquivo', 'call' => "editar({id})"]],
    ]);

    expect($html)
        ->toContain('value="11" wire:model.live="escolhidos"')->not->toContain('value="12" wire:model.live="escolhidos"')
        ->toContain('wire:click.prevent="editar(11)"')->toContain('wire:click.prevent="editar(12)"')
        ->toContain('ops-file-tag">ADS TÁCITA')
        ->not->toContain('href="/d/2"');
});

it('os anexos (<x-files.attachments>) usam o padrão: miniatura, carrossel e excluir/baixar pelo id', function () {
    $file = (new App\Models\File())->forceFill(['id' => 31, 'file_name' => 'FOTO_OBRA', 'ext' => 'jpg']);
    $html = Blade::render('<x-files.attachments :files="$files" downloadAction="baixar" deleteAction="excluir" :card="false" />', ['files' => collect([$file])]);

    expect($html)
        ->toContain('data-ops-gallery=')->toContain('files/31')
        ->toContain('wire:click="baixar(31)"')->toContain('wire:click.prevent="excluir(31)"')
        ->not->toContain('carousel')->not->toContain('<style');
});

it('o resto do sistema troca imagem que não carrega pela marca de imagem indisponível (sem onerror por tela)', function () {
    expect(file_get_contents(resource_path('js/ops/index.js')))->toContain("import './img-fallback'")
        ->and(file_get_contents(resource_path('js/ops/img-fallback.js')))->toContain('ops-img-missing')
        ->and(file_get_contents(resource_path('sass/ops/_files.scss')))->toContain('img.ops-img-missing');
});
