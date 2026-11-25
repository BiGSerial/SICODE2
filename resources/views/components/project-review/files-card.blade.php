@props(['files'])

{{-- Arquivos da nota nos modais da Análise de Projeto. "Baixar" chama `downloadFile(id)` do componente Livewire que usa o cartão. --}}
<details class="pr-card" open x-data="{ service: 'all' }">
    <summary class="pr-card-head">
        <i class="ri-folder-3-line" aria-hidden="true"></i>
        <h6 class="pr-card-title">Arquivos do projeto</h6>
        <span class="pr-card-aside"><x-ops.badge sm tone="muted" :label="$files->count() . ($files->count() === 1 ? ' arquivo' : ' arquivos')" hint="Arquivos da nota em todos os serviços" /></span>
    </summary>
    <div class="pr-card-body">
        @if ($files->isEmpty())
            <div class="pr-empty">Nenhum arquivo anexado à nota.</div>
        @else
            @php $services = $files->map(fn ($f) => ['id' => (string) ($f->service_id ?? 'outros'), 'name' => $f->Service->service ?? 'Outros'])->unique('id')->values(); @endphp
            @if ($services->count() > 1)
                <div class="mb-2">
                    <label class="visually-hidden" for="prFilesService">Serviço</label>
                    <select id="prFilesService" class="form-select form-select-sm w-auto" x-model="service">
                        <option value="all">Todos os serviços</option>
                        @foreach ($services as $svc)
                            <option value="{{ $svc['id'] }}">{{ $svc['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="pr-table-wrap">
                <table class="pr-table">
                    <colgroup><col style="width: 24%"><col><col style="width: 22%"><col style="width: 104px"></colgroup>
                    <thead><tr><th>Serviço</th><th>Arquivo</th><th>Enviado</th><th><span class="visually-hidden">Ação</span></th></tr></thead>
                    <tbody>
                        @foreach ($files as $file)
                            <tr wire:key="pr-file-{{ $file->id }}" x-show="service === 'all' || service === '{{ $file->service_id ?? 'outros' }}'">
                                <td class="text-truncate">{{ $file->Service->service ?? 'Outros' }}</td>
                                <td class="text-break">{{ $file->file_name . ($file->ext ? '.' . $file->ext : '') }}</td>
                                <td>{{ $file->created_at ? $file->created_at->format('d/m/Y H:i') : '—' }}</td>
                                <td>
                                    <button type="button" class="btn btn-outline-primary btn-sm" wire:click="downloadFile({{ $file->id }})" wire:loading.attr="disabled" wire:target="downloadFile({{ $file->id }})">
                                        <i class="ri-download-2-line" aria-hidden="true"></i> Baixar
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</details>