@if ($paginator->hasPages())
    <nav class="spager" aria-label="Pagination">
        <p class="spager-info">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} sur {{ $paginator->total() }}</p>
        <ul>
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pgb is-off" aria-hidden="true">‹<em> Précédent</em></span>
                @else
                    <a class="pgb" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Page précédente">‹<em> Précédent</em></a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="pgb-gap" aria-hidden="true">…</li>
                @else
                    @foreach ($element as $page => $url)
                        <li @class(['pgb-far' => abs($page - $paginator->currentPage()) > 1 && $page !== 1 && $page !== $paginator->lastPage()])>
                            @if ($page === $paginator->currentPage())
                                <span class="pgb is-on" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="pgb" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a class="pgb" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Page suivante"><em>Suivant </em>›</a>
                @else
                    <span class="pgb is-off" aria-hidden="true"><em>Suivant </em>›</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
