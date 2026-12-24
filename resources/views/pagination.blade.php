<div>
    @if ($paginator->hasPages())
        <nav class="actions" aria-label="Paginação">
            <button type="button" class="secondary" wire:click="previousPage" @disabled($paginator->onFirstPage())>Anterior</button>
            <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
            <button type="button" class="secondary" wire:click="nextPage" @disabled(! $paginator->hasMorePages())>Próxima</button>
        </nav>
    @endif
</div>
