@props([
    'files' => collect([]),
    'selectionModel' => 'selectedFiles',
])

{{-- Arquivos da nota por serviço (Consulta de nota). Padrão de arquivos: <x-ops.files> (docs/PADRAO_TELAS.md §9): miniatura de imagem
     e da 1ª página do PDF, carrossel do sistema (um só para a nota, navegando por todas as imagens) e lista dos demais.
     ADS tácita: só o superadm baixa e marca; os demais veem o arquivo com cadeado. Editar/excluir: superadm (files.manager.fileedit). --}}
@php
    use App\Models\Service;
    use App\Support\Files\FileItem;
    use Illuminate\Support\Str;

    $allFiles   = collect($files ?? []);
    $isSuperAdm = (bool) auth()->user()?->superadm;

    $services = Service::query()->select('id', 'uuid', 'service')->get();
    $byUuid   = $services->filter(fn ($svc) => $svc->uuid)->mapWithKeys(fn ($svc) => [(string) $svc->uuid => $svc->service]);
    $byId     = $services->mapWithKeys(fn ($svc) => [(string) $svc->id => $svc->service]);

    $serviceOf = function ($file) use ($byUuid, $byId): string {
        $key = trim((string) ($file->service_id ?? ''));

        return $key === '' ? 'Outros' : ((Str::isUuid($key) ? $byUuid->get($key) : $byId->get($key)) ?? 'Outros');
    };

    $grouped = $allFiles->sortBy('file_name')->groupBy($serviceOf);
    $ordered = $grouped->keys()->reject(fn ($key) => $key === 'Outros')->sort()->values()
        ->when($grouped->has('Outros'), fn ($keys) => $keys->push('Outros'))->all();

    $item = function ($file) use ($isSuperAdm): FileItem {
        $restricted = (bool) $file->isTacitAdsRestricted();

        return FileItem::fromFile($file, $restricted && !$isSuperAdm, 'ADS tácita: download bloqueado')->with(
            meta: optional($file->created_at)->format('d/m/Y H:i'),
            tag: $isSuperAdm && $restricted ? 'ADS TÁCITA' : null,
        );
    };

    $itemsBy = collect($ordered)->mapWithKeys(fn ($service) => [$service => $grouped->get($service)->map($item)->values()]);
    $idsBy   = $itemsBy->map(fn ($items) => $items->reject(fn (FileItem $i) => $i->locked)->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
    $allIds  = $idsBy->flatten()->values()->all();

    $actions = $isSuperAdm ? [
        ['icon' => 'ri-pencil-line', 'label' => 'Editar arquivo', 'call' => "\$dispatchTo('files.manager.fileedit', 'editFile', [{id}])"],
        // A confirmação é do próprio Fileedit (deleteFile → alerta), como antes.
        ['icon' => 'ri-delete-bin-line', 'label' => 'Excluir arquivo', 'call' => "\$dispatchTo('files.manager.fileedit', 'deleteFile', [{id}])", 'danger' => true],
    ] : [];

    $gallery = 'note-files-' . Str::random(6);
    $label   = fn (string $service) => $service === 'Outros' ? 'Outros (sem serviço)' : $service;
@endphp

<div class="ops-files-panel" x-data="{
    service: @js($ordered[0] ?? 'all'),
    ids: @js($idsBy),
    all: @js($allIds),
    pickAll() { $wire.set(@js($selectionModel), this.service === 'all' ? this.all : (this.ids[this.service] || [])) },
    clear() { $wire.set(@js($selectionModel), []) },
    remember() { try { localStorage.setItem('note-attachments-selected-service', this.service) } catch (e) {} },
}" x-init="try { const saved = localStorage.getItem('note-attachments-selected-service'); if (saved && (saved === 'all' || ids[saved])) { service = saved } } catch (e) {}">

    <div class="ops-files-panel-head">
        <span class="ops-files-panel-title">Arquivos por serviço</span>
        <span class="ops-files-panel-count">{{ count($ordered) }} {{ count($ordered) === 1 ? 'serviço' : 'serviços' }} · {{ $allFiles->count() }} {{ $allFiles->count() === 1 ? 'arquivo' : 'arquivos' }}</span>
    </div>

    @if ($ordered)
        <div class="ops-files-panel-tools">
            <label class="ops-files-panel-label" for="{{ $gallery }}-service">Serviço</label>
            <select class="form-select form-select-sm" id="{{ $gallery }}-service" x-model="service" x-on:change="remember()">
                <option value="all">Todos ({{ $allFiles->count() }})</option>
                @foreach ($ordered as $service)
                    <option value="{{ $service }}">{{ $label($service) }} ({{ $itemsBy[$service]->count() }})</option>
                @endforeach
            </select>
            <span class="ops-files-panel-spacer"></span>
            <button type="button" class="btn btn-sm btn-outline-primary" x-on:click="pickAll()"><i class="ri-checkbox-multiple-line" aria-hidden="true"></i> Selecionar todos</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="clear()">Limpar seleção</button>
        </div>
    @endif

    @forelse ($ordered as $service)
        <section class="ops-files-panel-group" wire:key="note-files-{{ Str::slug($service) }}" x-show="service === 'all' || service === @js($service)">
            <h6 class="ops-files-panel-group-title" x-show="service === 'all'">{{ $label($service) }} <span>{{ $itemsBy[$service]->count() }}</span></h6>
            <x-ops.files :files="$itemsBy[$service]" :gallery="$gallery" :select="$selectionModel" :actions="$actions" />
        </section>
    @empty
        <p class="ops-files-empty mb-0">Sem arquivos anexados.</p>
    @endforelse
</div>
