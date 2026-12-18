{{--
View contract:
- Expects: $documentLinks (available files only) and $documentsOnRequest, from
  ProductController::documentLinks(); $remainingDownloads and $techSheetMonthlyLimit.
- Notes: the download routes belong to the Documents module, which authorizes and counts them.
--}}
<div class="product-documents">
    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
        <h2 class="text-sm font-semibold text-slate-900">Documentos</h2>
        @if(! is_null($remainingDownloads))
            <p class="text-xs text-slate-500">Ficha técnica: {{ $remainingDownloads }}/{{ $techSheetMonthlyLimit }} descargas restantes este mes</p>
        @endif
    </div>

    @if($documentLinks !== [])
        <ul class="mt-2 flex flex-wrap gap-2">
            @foreach($documentLinks as $link)
                <li class="max-w-full">
                    <a
                        href="{{ $link['url'] }}"
                        class="product-document focus-ring"
                        aria-label="{{ $link['action'] }}"
                        title="{{ $link['action'] }}"
                        @if($link['external']) target="_blank" rel="noopener noreferrer" @endif
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            @if($link['external'])
                                <polygon points="6 4 19 12 6 20 6 4"/>
                            @else
                                <path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/>
                            @endif
                        </svg>
                        <span class="truncate">{{ $link['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @if($documentsOnRequest !== [])
        <p class="mt-2 text-xs text-slate-500">Pídele a tu asesor: {{ implode(', ', $documentsOnRequest) }}.</p>
    @elseif($documentLinks === [])
        <p class="mt-1 text-sm text-slate-500">Este producto no tiene documentos cargados. Pídelos a tu asesor comercial.</p>
    @endif
</div>
