@php
    $footerCategories = $footerTopCategories ?? collect();
@endphp

<footer class="mt-8 border-t border-slate-200 bg-white/95">
    <div class="px-4 py-10 sm:px-6 lg:px-8">
        <div class="grid gap-8 md:grid-cols-2 xl:grid-cols-5">
            <section>
                <p class="text-xs font-semibold text-slate-500">Import Corporal Medical SAS</p>
                <div class="mt-3 flex items-start gap-3">
                    <img src="{{ asset('images/import-corporal-logo.png') }}" alt="Import Corporal Medical SAS" class="h-12 w-auto">
                    <p class="text-sm text-slate-600">Distribuidores mayoristas de productos de fisioterapia.</p>
                </div>
            </section>

            <section>
                <h2 class="text-sm font-semibold text-slate-900">Accesos Directos</h2>
                <ul class="mt-3 space-y-2">
                    <li>
                        <a href="{{ route('catalog.index') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Catálogo</a>
                    </li>
                    @auth
                    <li>
                        <a href="{{ route('cart.index') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Carrito</a>
                    </li>
                    @else
                    <li>
                        <a href="{{ route('login') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Iniciar sesión</a>
                    </li>
                    @endauth
                </ul>
            </section>

            <section>
                <h2 class="text-sm font-semibold text-slate-900">Legal</h2>
                <ul class="mt-3 space-y-2">
                    <li>
                        <a href="{{ route('legal.returns') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Política de devoluciones</a>
                    </li>
                    <li>
                        <a href="{{ route('legal.privacy') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Política de privacidad</a>
                    </li>
                    <li>
                        <a href="{{ route('legal.treatment') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Aviso de tratamiento</a>
                    </li>
                    <li>
                        <a href="{{ route('legal.terms') }}" class="text-sm text-slate-600 transition hover:text-brand-primary">Términos y condiciones</a>
                    </li>
                </ul>
            </section>

            <section>
                <h2 class="text-sm font-semibold text-slate-900">Categorías</h2>
                <ul class="mt-3 space-y-2">
                    @forelse($footerCategories as $category)
                        <li>
                            <a href="{{ route('catalog.index', ['category_id' => $category->id]) }}" class="text-sm text-slate-600 transition hover:text-brand-primary">{{ $category->name }}</a>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">Sin categorías destacadas</li>
                    @endforelse
                </ul>
            </section>

            <section>
                <h2 class="text-sm font-semibold text-slate-900">&iquest;En qu&eacute; te podemos ayudar?</h2>
                <ul class="mt-3 space-y-2 text-sm text-slate-600">
                    @php
                        $footerWhatsappUrl = ($currentAdvisor ?? null)?->whatsappUrl('Hola, vengo desde la plataforma.') ?? $supportWhatsappUrl;
                        $footerEmail = ($currentAdvisor ?? null)?->email ?: config('legal.controller.email');
                    @endphp
                    @if($footerWhatsappUrl)
                        <li>
                            <a href="{{ $footerWhatsappUrl }}" target="_blank" rel="noopener noreferrer" class="transition hover:text-brand-primary">WhatsApp de asesor&iacute;a</a>
                        </li>
                    @endif
                    <li>
                        @if($supportPhone)
                            <a href="tel:{{ $supportPhone }}" class="transition hover:text-brand-primary">{{ $supportPhone }}</a>
                        @endif
                    </li>
                    <li>
                        <a href="mailto:{{ $footerEmail }}" class="transition hover:text-brand-primary">{{ Str::before($footerEmail, '@') }}@<wbr>{{ Str::after($footerEmail, '@') }}</a>
                    </li>
                    <li>Armenia, Quindío</li>
                </ul>
            </section>
        </div>
    </div>
</footer>
