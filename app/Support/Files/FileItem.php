<?php

namespace App\Support\Files;

use App\Models\{EvidenceFile, File};
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Um arquivo como as telas mostram (<x-ops.files>, <x-ops.dropzone>): nome, tipo, tamanho, miniatura e ações.
 * Padrão em docs/PADRAO_TELAS.md §9. Imagem abre no carrossel (`preview`); PDF ganha miniatura da 1ª página no navegador.
 */
final class FileItem
{
    public const IMAGES = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];

    /** Ícone (Remix) e tom por extensão: o mesmo em toda tela. */
    private const ICONS = [
        'pdf'  => ['ri-file-pdf-line', 'red'],
        'doc'  => ['ri-file-word-line', 'blue'],
        'docx' => ['ri-file-word-line', 'blue'],
        'xls'  => ['ri-file-excel-2-line', 'green'],
        'xlsx' => ['ri-file-excel-2-line', 'green'],
        'csv'  => ['ri-file-excel-2-line', 'green'],
        'ppt'  => ['ri-file-ppt-line', 'amber'],
        'pptx' => ['ri-file-ppt-line', 'amber'],
        'zip'  => ['ri-file-zip-line', 'muted'],
        'rar'  => ['ri-file-zip-line', 'muted'],
        '7z'   => ['ri-file-zip-line', 'muted'],
        'dwg'  => ['ri-ruler-2-line', 'teal'],
        'dxf'  => ['ri-ruler-2-line', 'teal'],
        'kml'  => ['ri-map-pin-line', 'teal'],
        'kmz'  => ['ri-map-pin-line', 'teal'],
        'txt'  => ['ri-file-text-line', 'muted'],
        'msg'  => ['ri-mail-line', 'blue'],
        'eml'  => ['ri-mail-line', 'blue'],
    ];

    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $ext,
        public readonly ?int $size = null,
        public readonly ?string $meta = null,
        public readonly ?string $preview = null,
        public readonly ?string $thumb = null,
        public readonly ?string $download = null,
        public readonly bool $locked = false,
        public readonly ?string $lockedReason = null,
        public readonly int|string|null $id = null,
        public readonly ?string $tag = null,
    ) {
    }

    /** Cópia com alguns campos trocados (ex.: `meta` com a data, `tag` "ADS TÁCITA", `locked`). */
    public function with(mixed ...$changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    /** Aceita File, EvidenceFile, upload temporário do Livewire, FileItem ou array com as mesmas chaves do construtor. */
    public static function of(mixed $file): self
    {
        return match (true) {
            $file instanceof self                  => $file,
            $file instanceof File                  => self::fromFile($file),
            $file instanceof EvidenceFile          => self::fromEvidence($file),
            $file instanceof TemporaryUploadedFile => self::fromUpload($file),
            is_array($file)                        => new self(...self::normalize($file)),
            default                                => throw new \InvalidArgumentException('Arquivo sem formato conhecido para <x-ops.files>.'),
        };
    }

    public static function fromFile(File $file, bool $locked = false, ?string $lockedReason = null): self
    {
        $ext   = mb_strtolower((string) $file->ext);
        $image = in_array($ext, self::IMAGES, true);
        $meta  = array_filter([
            $file->Service?->service ? mb_strtoupper($file->Service->service) : null,
            $file->User?->name,
        ]);

        return new self(
            key: 'file-' . $file->id,
            name: $file->display_name,
            ext: $ext,
            size: isset($file->getAttributes()['size']) ? (int) $file->getAttributes()['size'] : null,
            meta: $meta ? implode(' · ', $meta) : null,
            preview: $locked ? null : route('files.preview', ['file' => $file->id]),
            thumb: !$locked && $image ? route('files.preview', ['file' => $file->id, 'thumbnail' => 1]) : null,
            download: $locked ? null : route('files.download', ['file' => $file->id]),
            locked: $locked,
            lockedReason: $lockedReason,
            id: $file->id,
        );
    }

    public static function fromEvidence(EvidenceFile $file): self
    {
        $ext   = mb_strtolower((string) ($file->extension ?: pathinfo((string) $file->original_name, PATHINFO_EXTENSION)));
        $image = in_array($ext, self::IMAGES, true);

        return new self(
            key: 'evidence-' . $file->id,
            name: (string) ($file->original_name ?: $file->stored_name),
            ext: $ext,
            size: $file->size ? (int) $file->size : null,
            meta: collect([$file->user?->name, $file->uploaded_at?->format('d/m/Y H:i')])->filter()->implode(' · ') ?: null,
            preview: route('files.evidence.preview', ['file' => $file->id]),
            thumb: $image ? route('files.evidence.preview', ['file' => $file->id, 'thumbnail' => 1]) : null,
            download: route('files.evidence.preview', ['file' => $file->id]),
            id: $file->id,
        );
    }

    /** Arquivo ainda não salvo (antes de gravar): imagem mostra a prévia temporária do Livewire, quando o disco permite. */
    public static function fromUpload(TemporaryUploadedFile $file): self
    {
        $ext   = mb_strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension()));
        $image = in_array($ext, self::IMAGES, true);
        $url   = null;

        if ($image) {
            try {
                $url = $file->temporaryUrl();
            } catch (\Throwable) {
                $url = null;
            }
        }

        return new self(
            key: $file->getFilename(),
            name: $file->getClientOriginalName(),
            ext: $ext,
            size: (int) $file->getSize(),
            preview: $url,
            thumb: $url,
        );
    }

    public function isImage(): bool
    {
        return in_array($this->ext, self::IMAGES, true);
    }

    public function isPdf(): bool
    {
        return $this->ext === 'pdf';
    }

    /** Vai para o carrossel: imagem com endereço de visualização. */
    public function opensGallery(): bool
    {
        return $this->isImage() && $this->preview !== null;
    }

    /** Mostra miniatura (imagem do servidor ou 1ª página do PDF desenhada no navegador). */
    public function hasThumb(): bool
    {
        return ($this->isImage() && $this->thumb !== null) || ($this->isPdf() && $this->preview !== null);
    }

    /** @return array{0: string, 1: string} ícone ri-* e tom (green|blue|amber|red|teal|muted) */
    public function icon(): array
    {
        if ($this->isImage()) {
            return ['ri-image-line', 'teal'];
        }

        return self::ICONS[$this->ext] ?? ['ri-file-line', 'muted'];
    }

    public function sizeLabel(): ?string
    {
        if ($this->size === null) {
            return null;
        }

        return self::humanSize($this->size);
    }

    public static function humanSize(int $bytes): string
    {
        return match (true) {
            $bytes < 1024        => $bytes . ' B',
            $bytes < 1024 * 1024 => number_format($bytes / 1024, 0, ',', '.') . ' KB',
            default              => number_format($bytes / 1024 / 1024, 1, ',', '.') . ' MB',
        };
    }

    /** @return array<string, mixed> */
    private static function normalize(array $data): array
    {
        $name = (string) ($data['name'] ?? 'arquivo');

        return [
            'key'          => (string) ($data['key'] ?? md5($name . ($data['preview'] ?? $data['download'] ?? ''))),
            'name'         => $name,
            'ext'          => mb_strtolower((string) ($data['ext'] ?? pathinfo($name, PATHINFO_EXTENSION))),
            'size'         => isset($data['size']) ? (int) $data['size'] : null,
            'meta'         => $data['meta'] ?? null,
            'preview'      => $data['preview'] ?? null,
            'thumb'        => $data['thumb'] ?? null,
            'download'     => $data['download'] ?? null,
            'locked'       => (bool) ($data['locked'] ?? false),
            'lockedReason' => $data['lockedReason'] ?? null,
            'id'           => $data['id'] ?? null,
        ];
    }
}
