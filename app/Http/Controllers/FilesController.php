<?php

namespace App\Http\Controllers;

use App\Models\{EvidenceFile, File, FileDownloadBatch};
use App\Services\Files\{EvidenceFileService, EvidenceThumbnailService, FileStorageService, FileThumbnailService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class FilesController extends Controller
{
    private function ensureTacitDownloadPermission(File $file): void
    {
        $user = auth()->user();
        abort_if(!$user, 403, 'Não autorizado.');

        if ($file->isTacitAdsRestricted() && !$user->superadm) {
            abort(403, 'Download bloqueado: ADS tácita disponível apenas para SUPERADM.');
        }
    }

    public function main()
    {
        return view('files.managerfiles');
    }

    /**
     * Arquivo do Azure Blob servido pelo SICODE (modo proxy de url()/temporaryUrl()): o navegador não precisa alcançar
     * o Storage (Private Endpoint). A URL é assinada e com validade (rota `signed`) e só abre para usuário logado.
     */
    public function blob(Request $request, string $disk, string $path)
    {
        abort_unless(config("filesystems.disks.{$disk}.driver") === 'azure-blob', 404);
        abort_if($path === '' || str_contains('/' . $path . '/', '/../'), 404);

        $storage = Storage::disk($disk);
        abort_unless($storage->exists($path), 404, 'Arquivo não encontrado.');

        $name = FileStorageService::safeDownloadName($request->query('name') ?: basename($path));

        return $storage->response($path, $name, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff'], $request->boolean('dl') ? 'attachment' : 'inline');
    }

    public function download(File $file, FileStorageService $storage)
    {
        // Autorização (ajuste Gate/policy conforme seu app)
        // abort_if(Gate::denies('view-file', $file), 403);

        $this->ensureTacitDownloadPermission($file);

        if (!$storage->exists($file)) {
            abort(404, 'Arquivo não encontrado.');
        }

        return $storage->download($file);
    }

    public function preview(
        Request $request,
        File $file,
        FileStorageService $storage,
        FileThumbnailService $thumbnails
    ) {
        $this->ensureTacitDownloadPermission($file);

        $rawPath = ltrim((string) $file->path, '/');
        $name    = pathinfo($file->file_name, PATHINFO_FILENAME) . '.' . $file->ext;

        if ($request->boolean('thumbnail')) {
            $thumbnail = $thumbnails->ensure($file);

            if ($thumbnail && $storage->disk($storage->diskName($thumbnail->disk))->exists($thumbnail->path)) {
                return response($storage->disk($storage->diskName($thumbnail->disk))->get($thumbnail->path), 200, [
                    'Content-Type'        => $thumbnail->mime ?: 'image/webp',
                    'Content-Disposition' => 'inline; filename="' . addslashes(pathinfo($name, PATHINFO_FILENAME) . '.webp') . '"',
                    'Cache-Control'       => 'private, max-age=86400',
                ]);
            }
        }

        if ($storage->exists($file)) {
            return response($storage->get($file), 200, [
                'Content-Type'        => $storage->mimeType($file),
                'Content-Disposition' => 'inline; filename="' . addslashes($name) . '"',
                'Cache-Control'       => 'private, max-age=300',
            ]);
        }

        $storageCandidates = array_values(array_unique(array_filter([
            $rawPath,
            Str::startsWith($rawPath, 'storage/') ? Str::after($rawPath, 'storage/') : null,
        ])));

        foreach ($storageCandidates as $candidate) {
            if (Storage::exists($candidate)) {
                $mime = Storage::mimeType($candidate) ?: 'application/octet-stream';

                return response(Storage::get($candidate), 200, [
                    'Content-Type'        => $mime,
                    'Content-Disposition' => 'inline; filename="' . addslashes($name) . '"',
                    'Cache-Control'       => 'private, max-age=300',
                ]);
            }

            if (Storage::disk('public')->exists($candidate)) {
                $mime = Storage::disk('public')->mimeType($candidate) ?: 'application/octet-stream';

                return response(Storage::disk('public')->get($candidate), 200, [
                    'Content-Type'        => $mime,
                    'Content-Disposition' => 'inline; filename="' . addslashes($name) . '"',
                    'Cache-Control'       => 'private, max-age=300',
                ]);
            }
        }

        $fsCandidates = array_values(array_unique(array_filter([
            public_path($rawPath),
            public_path('storage/' . $rawPath),
            storage_path('app/public/' . $rawPath),
            storage_path('app/' . $rawPath),
        ])));

        foreach ($fsCandidates as $candidate) {
            if (is_file($candidate)) {
                $mime = @mime_content_type($candidate) ?: 'application/octet-stream';

                return response()->file($candidate, [
                    'Content-Type'        => $mime,
                    'Content-Disposition' => 'inline; filename="' . addslashes($name) . '"',
                    'Cache-Control'       => 'private, max-age=300',
                ]);
            }
        }

        abort(404, 'Arquivo não encontrado para visualização.');
    }

    public function previewEvidence(
        EvidenceFile $file,
        EvidenceFileService $evidence,
        EvidenceThumbnailService $thumbnails,
        Request $request
    ) {
        $user = $request->user();
        abort_if(!$user, 403, 'Nao autorizado.');

        $allowed = app(\App\Services\Closure\ClosureWorkService::class)->canViewEvidenceOf($file->evidenciable, $user);
        abort_if($allowed === false, 403, 'Sem acesso a esta evidencia.');

        if (!$evidence->exists($file)) {
            abort(404, 'Arquivo de evidencia nao encontrado para visualizacao.');
        }

        $name = $file->original_name ?: $file->stored_name ?: 'evidencia';

        if ($request->boolean('thumbnail')) {
            $thumbnail = $thumbnails->ensure($file);

            if ($thumbnail) {
                return response(
                    Storage::disk($thumbnail['disk'])->get($thumbnail['path']),
                    200,
                    [
                        'Content-Type'        => 'image/webp',
                        'Content-Disposition' => 'inline; filename="' . addslashes(pathinfo($name, PATHINFO_FILENAME) . '.webp') . '"',
                        'Cache-Control'       => 'private, max-age=86400',
                    ]
                );
            }
        }

        $mime   = strtolower((string) $evidence->mimeType($file));
        $inline = in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'], true);

        return response($evidence->get($file), 200, [
            'Content-Type'           => $inline ? $mime : 'application/octet-stream',
            'Content-Disposition'    => ($inline ? 'inline' : 'attachment') . '; filename="' . addslashes($name) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=300',
        ]);
    }

    public function zipSelected(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        $note   = (string) $request->query('note', 'Arquivos');
        $noteId = (int) $request->query('note_id', 0);

        if (empty($ids)) {
            return back()->with('error', 'Nenhum arquivo selecionado.');
        }

        if ($noteId <= 0) {
            abort(422, 'Contexto da nota inválido para gerar ZIP.');
        }

        $files = File::whereIn('id', $ids)
            ->where(function ($query) use ($noteId, $note) {
                $query->where('note_id', $noteId);

                if (trim($note) !== '') {
                    $query->orWhere('file_name', 'like', '%' . $note . '%')
                        ->orWhere('original_name', 'like', '%' . $note . '%');
                }
            })
            ->get();

        if ($files->isEmpty()) {
            abort(404, 'Arquivos não encontrados.');
        }

        $user = auth()->user();
        abort_if(!$user, 403, 'Não autorizado.');

        if (!$user->superadm && $files->contains(fn (File $file) => $file->isTacitAdsRestricted())) {
            abort(403, 'Download ZIP bloqueado: contém ADS tácita (apenas SUPERADM).');
        }

        $safeNote = preg_replace('/[^A-Za-z0-9_\-]/', '_', $note) ?: 'Arquivos';
        $zipFile  = storage_path('app/tmp/Arquivos-' . $safeNote . '-' . hash('crc32', microtime(true)) . '.zip');

        if (!Storage::exists('tmp')) {
            Storage::makeDirectory('tmp');
        }

        $zip = new ZipArchive();

        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Não foi possível criar o arquivo ZIP.');
        }

        $usedNames = [];
        $added     = 0;
        $storage   = app(FileStorageService::class);

        $tempCopies = [];

        foreach ($files as $file) {
            if ($storage->exists($file)) {
                $tempCopy = $storage->temporaryLocalCopy($file);

                if (!$tempCopy) {
                    continue;
                }

                if (!$storage->matchesStoredChecksum($file, $tempCopy)) {
                    foreach ($tempCopies as $copy) {
                        if (is_file($copy)) {
                            @unlink($copy);
                        }
                    }

                    $zip->close();
                    @unlink($zipFile);
                    @unlink($tempCopy);

                    abort(409, 'Checksum divergente para o arquivo ' . ($file->original_name ?: $file->file_name) . '.');
                }

                // Nome do arquivo no sistema (file_name + extensão), como no download individual.
                $name     = FileStorageService::safeDownloadName($file->display_name);
                $ext      = pathinfo($name, PATHINFO_EXTENSION) !== '' ? '.' . pathinfo($name, PATHINFO_EXTENSION) : '';
                $baseName = $ext !== '' ? substr($name, 0, -strlen($ext)) : $name;

                // Evita sobrescrever arquivos com o mesmo nome dentro do ZIP.
                if (isset($usedNames[$name])) {
                    $usedNames[$name]++;
                    $name = $baseName . ' (' . $usedNames[$name] . ')' . $ext;
                } else {
                    $usedNames[$name] = 1;
                }

                $zip->addFile($tempCopy, $name);
                $tempCopies[] = $tempCopy;
                $added++;
            }
        }

        $zip->close();

        foreach ($tempCopies as $tempCopy) {
            if (is_file($tempCopy)) {
                @unlink($tempCopy);
            }
        }

        if ($added === 0) {
            @unlink($zipFile);
            abort(404, 'Nenhum arquivo disponível para compactação.');
        }

        return response()->download($zipFile)->deleteFileAfterSend(true);
    }
    public function downloadBatch(FileDownloadBatch $batch)
    {
        abort_unless((string) $batch->user_id === (string) auth()->id(), 403);
        abort_unless($batch->status === "ready" && $batch->expires_at?->isFuture(), 410, "Este link de download expirou.");
        $disk = Storage::disk($batch->disk ?: "local");
        abort_unless($batch->path && $disk->exists($batch->path), 404, "Arquivo ZIP não encontrado.");

        $absolutePath = $disk->path($batch->path);
        clearstatcache(true, $absolutePath);
        abort_unless(is_file($absolutePath) && filesize($absolutePath) > 0, 404, "Arquivo ZIP vazio ou indisponível.");

        return response()->download($absolutePath, $batch->download_name ?: "arquivos.zip", [
            "Content-Type"  => "application/zip",
            "Cache-Control" => "private, no-store",
        ]);
    }
}
