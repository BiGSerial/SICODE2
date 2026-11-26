{{-- Paginação das listas da Qualidade no formato do <x-ops.pager> (links GET). Uso: ->links('quality._pagination') --}}
<div class="ops-pager">
    <div class="ops-pager-links">
        @if ($paginator->hasPages())
            <ul class="pagination pagination-sm">
                <li class="page-item {{ $paginator->onFirstPage() ? 'disabled' : '' }}">
                    @if ($paginator->onFirstPage())<span class="page-link">Anterior</span>@else<a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Anterior</a>@endif
                </li>
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>
                    @else
                        @foreach ($element as $page => $url)
                            <li class="page-item {{ $page == $paginator->currentPage() ? 'active' : '' }}" @if ($page == $paginator->currentPage()) aria-current="page" @endif>
                                @if ($page == $paginator->currentPage())<span class="page-link">{{ $page }}</span>@else<a class="page-link" href="{{ $url }}">{{ $page }}</a>@endif
                            </li>
                        @endforeach
                    @endif
                @endforeach
                <li class="page-item {{ $paginator->hasMorePages() ? '' : 'disabled' }}">
                    @if ($paginator->hasMorePages())<a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Próxima</a>@else<span class="page-link">Próxima</span>@endif
                </li>
            </ul>
        @endif
    </div>
    <div class="ops-pager-info">
        @if ($paginator->total())
            Exibindo <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> de <strong>{{ number_format($paginator->total(), 0, ',', '.') }}</strong>
        @else
            Nenhum registro
        @endif
    </div>
</div>
