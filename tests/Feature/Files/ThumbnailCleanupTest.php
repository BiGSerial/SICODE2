<?php

use App\Http\Livewire\Files\Manager\Fileedit;
use App\Models\{EvidenceFile, File, Note, User};
use App\Models\Files\FileDerivative;
use App\Services\Files\{EvidenceFileService, EvidenceThumbnailService, FileThumbnailService, FileUploadService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Livewire\Livewire;
use Tests\Unit\Files\FakeAzureBlob;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->note = Note::create(['note' => uniqid('4'), 'type_note' => 1]);
    $this->user = User::factory()->create(['superadm' => true, 'admin' => true]);
    $this->make = function (): File {
        $path = 'sp/arquivos/foto.jpg';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('foto.jpg', 80, 60)->getContent());
        $file = File::create(['note_id' => $this->note->id, 'user_id' => $this->user->id, 'file_name' => 'foto', 'path' => $path, 'disk' => 'local', 'ext' => 'jpg']);
        app(FileThumbnailService::class)->ensure($file);

        return $file->fresh();
    };
});

it('excluir a imagem no Gerenciador de arquivos apaga também a miniatura', function () {
    $file  = ($this->make)();
    $thumb = $file->thumbnail->path;
    Storage::disk('local')->assertExists([$file->path, $thumb]);

    Livewire::actingAs($this->user)->test(Fileedit::class)->set('file', $file)->call('fileConfirmDelete');

    expect(File::find($file->id))->toBeNull()->and(FileDerivative::count())->toBe(0);
    Storage::disk('local')->assertMissing([$file->path, $thumb]);
});

it('transação desfeita mantém a miniatura', function () {
    $file = ($this->make)();

    try {
        DB::transaction(function () use ($file) {
            $file->delete();

            throw new RuntimeException('desfaz');
        });
    } catch (RuntimeException) {
    }

    expect(File::find($file->id))->not->toBeNull();
    Storage::disk('local')->assertExists($file->thumbnail->path);
});

it('miniatura que ficou num disco agora desativado não impede a exclusão', function () {
    $file = ($this->make)();
    config(['sicode.storage.local_fallback' => false]);

    $file->delete();

    expect(File::find($file->id))->toBeNull();
});

it('no Azure a miniatura sai do container; em somente leitura, fica', function (bool $readOnly) {
    config(['sicode.storage.disk_aliases' => ['local' => 'azure_local', 'public' => 'azure_public'], 'sicode.storage.local_fallback' => false]);
    $azure = FakeAzureBlob::install(['read_only' => $readOnly]);
    $azure->put('thumbnails/files/1/foto.webp', 'mini');
    $file = File::create(['note_id' => $this->note->id, 'user_id' => $this->user->id, 'file_name' => 'foto', 'path' => 'sp/foto.jpg', 'disk' => 'local', 'ext' => 'jpg']);
    FileDerivative::create(['file_id' => $file->id, 'kind' => 'thumbnail', 'disk' => 'azure_local', 'path' => 'thumbnails/files/1/foto.webp']);

    $file->delete();

    expect(isset($azure->blobs['thumbnails/files/1/foto.webp']))->toBe($readOnly);
})->with([false, true]);

it('trocar a imagem por um PDF não deixa a miniatura antiga', function () {
    $file  = ($this->make)();
    $thumb = $file->thumbnail->path;

    app(FileUploadService::class)->replace($file, UploadedFile::fake()->create('novo.pdf', 5, 'application/pdf'), 'arquivos', 'novo', 'pdf');

    Storage::disk('local')->assertMissing($thumb);
    expect(FileDerivative::count())->toBe(0);
});

it('apagar a evidência do armazenamento leva a miniatura', function () {
    Storage::disk('public')->put('sp/ev.jpg', UploadedFile::fake()->image('ev.jpg', 80, 60)->getContent());
    $evidence     = new EvidenceFile(['original_name' => 'ev.jpg', 'stored_name' => 'ev.jpg', 'disk' => 'public', 'path' => 'sp/ev.jpg', 'extension' => 'jpg']);
    $evidence->id = 77;
    $thumb        = app(EvidenceThumbnailService::class)->ensure($evidence);
    Storage::disk('public')->assertExists($thumb['path']);

    expect(app(EvidenceFileService::class)->deletePhysical($evidence))->toBeTrue();
    Storage::disk('public')->assertMissing([$thumb['path'], 'sp/ev.jpg']);
});
