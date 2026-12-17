<?php

use App\Support\Files\FileItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Livewire\TemporaryUploadedFile;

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

    $upload = TemporaryUploadedFile::createFromLivewire(
        basename(Storage::disk('tmp-for-tests')->putFile('livewire-tmp', UploadedFile::fake()->create('relatorio.pdf', 10, 'application/pdf')))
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
