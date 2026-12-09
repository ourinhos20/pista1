@php
    $place = $shop['district'].', '.$shop['region'];
    $waIcon = '<svg viewBox="0 0 24 24" class="size-5 shrink-0 fill-current" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.4.6c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.4 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.4.2.5.3.1.2.1.7-.1 1.3Z"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $shop['name'] }} · Oficina mecânica no {{ $shop['district'] }}, São Paulo</title>
    <meta name="description" content="Oficina mecânica no {{ $place }}. Revisão, freios, suspensão, injeção eletrônica, motor, elétrica, embreagem e câmbio. Agende pelo site ou pelo WhatsApp {{ $shop['phone'] }}.">
    <meta name="theme-color" content="#0b0b0d">
    <link rel="icon" href="/images/pista1-icon.svg" type="image/svg+xml">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:title" content="{{ $shop['name'] }} · {{ $shop['district'] }}, São Paulo">
    <meta property="og:description" content="Revisão, freios, suspensão, injeção eletrônica e reparos mecânicos. Agende pelo site ou pelo WhatsApp {{ $shop['phone'] }}.">
    <meta property="og:image" content="{{ url('/images/pista1-og.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:url" content="{{ url('/') }}">
    <link rel="preload" as="image" href="/images/site/destaque.webp" fetchpriority="high">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800,900" rel="stylesheet">
    @vite('resources/css/site.css')
    <script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! $jsonLd !!}</script>
</head>
<body class="bg-white pb-[4.5rem] font-sans text-zinc-900 antialiased md:pb-0">

    {{-- Topo --}}
    <header class="sticky top-0 z-40 border-b border-white/10 bg-ink/95 text-white backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4">
            <a href="#inicio" class="shrink-0" aria-label="{{ $shop['name'] }}, início">
                <img src="/images/pista1-logo.png" alt="{{ $shop['name'] }}" class="h-10 w-auto" width="125" height="50">
            </a>
            <nav class="hidden items-center gap-6 text-sm font-medium text-zinc-300 lg:flex" aria-label="Seções">
                <a href="#servicos" class="hover:text-white">Serviços</a>
                <a href="#agendamento" class="hover:text-white">Agendamento</a>
                <a href="#como-funciona" class="hover:text-white">Como funciona</a>
                <a href="#duvidas" class="hover:text-white">Dúvidas</a>
                <a href="#endereco" class="hover:text-white">Endereço</a>
            </nav>
            <div class="flex items-center gap-2">
                <a href="{{ $wa }}" target="_blank" rel="noopener" class="hidden h-10 items-center gap-2 rounded-md border border-white/25 px-3 text-sm font-semibold hover:bg-white/10 sm:inline-flex">
                    {!! $waIcon !!} {{ $shop['phone'] }}
                </a>
                <a href="{{ route('agendar') }}" class="inline-flex h-10 items-center rounded-md bg-brand-dark px-4 text-sm font-semibold text-white hover:bg-brand">
                    Agendar horário
                </a>
            </div>
        </div>
    </header>

    <main id="inicio">
        {{-- Destaque --}}
        <section class="relative overflow-hidden bg-ink text-white">
            <img src="/images/site/destaque.webp" alt="" class="absolute inset-0 size-full object-cover object-[70%_center]" width="1600" height="1067" fetchpriority="high">
            <div class="absolute inset-0 bg-ink/75 md:bg-transparent md:bg-[linear-gradient(90deg,rgba(11,11,13,0.94)_0%,rgba(11,11,13,0.85)_45%,rgba(11,11,13,0.35)_100%)]" aria-hidden="true"></div>
            <div class="relative mx-auto max-w-6xl px-4 py-16 md:py-28">
                <p class="inline-flex items-center gap-2 text-sm font-semibold tracking-wide text-brand uppercase"><span class="h-0.5 w-8 bg-brand"></span> Mecânica automotiva</p>
                <h1 class="mt-3 max-w-2xl text-4xl leading-[1.05] font-black tracking-tight md:text-6xl">
                    Seu carro em boas mãos, <span class="text-brand">do diagnóstico à entrega.</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg text-zinc-200">
                    Manutenção preventiva e corretiva, diagnóstico eletrônico e reparos mecânicos.
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('agendar') }}" class="inline-flex h-14 items-center justify-center rounded-md bg-brand-dark px-7 text-base font-bold text-white hover:bg-brand">
                        Agendar horário
                    </a>
                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="inline-flex h-14 items-center justify-center gap-2 rounded-md border border-white/30 bg-ink/40 px-7 text-base font-semibold text-white hover:bg-white/10">
                        {!! $waIcon !!} Chamar no WhatsApp
                    </a>
                </div>
            </div>
        </section>


        {{-- Serviços --}}
        <section id="servicos" class="scroll-mt-16 py-16 md:py-24">
            <div class="mx-auto max-w-6xl px-4">
                <h2 class="text-3xl font-black tracking-tight md:text-4xl">Serviços</h2>
                <p class="mt-3 max-w-2xl text-zinc-600">O que está incluído em cada serviço.</p>
                <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($services as [$title, $text, $photo])
                        <article class="overflow-hidden rounded-lg border border-zinc-200 bg-white">
                            <img src="/images/site/{{ $photo }}.webp" alt="" class="aspect-[4/3] w-full object-cover" width="800" height="600" loading="lazy" decoding="async">
                            <div class="p-5">
                                <h3 class="text-lg font-bold">{{ $title }}</h3>
                                <p class="mt-2 text-[15px] leading-relaxed text-zinc-600">{{ $text }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
                <p class="mt-8 text-zinc-600">
                    Precisa de outro serviço?
                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="font-semibold text-brand-dark underline-offset-4 hover:underline">Pergunte pelo WhatsApp</a>.
                </p>
            </div>
        </section>

        {{-- Tipos de agendamento --}}
        <section id="agendamento" class="scroll-mt-16 border-y border-zinc-200 bg-zinc-50 py-16 md:py-24">
            <div class="mx-auto max-w-6xl px-4">
                <h2 class="text-3xl font-black tracking-tight md:text-4xl">Agendamento</h2>
                <p class="mt-3 max-w-2xl text-zinc-600">No site você vê os horários livres e reserva na hora. Escolha o tipo de atendimento:</p>
                <div class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($kinds as [$title, $text])
                        <div class="rounded-lg border border-zinc-200 bg-white p-6">
                            <h3 class="text-xl font-bold">{{ $title }}</h3>
                            <p class="mt-3 text-[15px] leading-relaxed text-zinc-600">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-8">
                    <a href="{{ route('agendar') }}" class="inline-flex h-14 items-center justify-center rounded-md bg-brand-dark px-7 text-base font-bold text-white hover:bg-brand">
                        Ver horários livres
                    </a>
                </div>
            </div>
        </section>

        {{-- Como funciona --}}
        <section id="como-funciona" class="scroll-mt-16 bg-ink py-16 text-white md:py-24">
            <div class="mx-auto grid max-w-6xl gap-12 px-4 lg:grid-cols-[1fr_22rem] lg:items-center">
                <div>
                    <h2 class="text-3xl font-black tracking-tight md:text-4xl">Como funciona</h2>
                    <ol class="mt-10 grid gap-8 sm:grid-cols-2">
                        @foreach ($steps as $i => [$title, $text])
                            <li class="border-t-2 border-brand pt-5">
                                <span class="text-sm font-bold text-zinc-400">{{ $i + 1 }}.</span>
                                <h3 class="mt-1 text-lg font-bold">{{ $title }}</h3>
                                <p class="mt-2 text-[15px] leading-relaxed text-zinc-400">{{ $text }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <img src="/images/site/ferramentas.webp" alt="" class="hidden aspect-[3/4] w-full rounded-lg object-cover lg:block" width="1200" height="800" loading="lazy" decoding="async">
            </div>
        </section>

        {{-- Dúvidas --}}
        <section id="duvidas" class="scroll-mt-16 py-16 md:py-24">
            <div class="mx-auto max-w-3xl px-4">
                <h2 class="text-3xl font-black tracking-tight md:text-4xl">Dúvidas frequentes</h2>
                <div class="mt-8 divide-y divide-zinc-200 border-y border-zinc-200">
                    @foreach ($faq as [$q, $a])
                        <details class="group py-4">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-semibold">
                                {{ $q }}
                                <span class="text-2xl leading-none font-normal text-zinc-400 group-open:rotate-45" aria-hidden="true">+</span>
                            </summary>
                            <p class="mt-3 text-zinc-600">{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Endereço e contato --}}
        <section id="endereco" class="scroll-mt-16 border-t border-zinc-200 bg-zinc-50 py-16 md:py-24">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 md:grid-cols-2 md:items-start">
                <div>
                    <h2 class="text-3xl font-black tracking-tight md:text-4xl">Endereço e horário</h2>
                    <p class="mt-4 max-w-md text-lg text-zinc-600">Para orçamento, diagnóstico ou serviço, agende antes de vir: o horário fica reservado para o seu carro.</p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <a href="{{ route('agendar') }}" class="inline-flex h-14 items-center justify-center rounded-md bg-brand-dark px-7 text-base font-bold text-white hover:bg-brand">
                            Agendar horário
                        </a>
                        <a href="{{ $wa }}" target="_blank" rel="noopener" class="inline-flex h-14 items-center justify-center gap-2 rounded-md border border-zinc-300 bg-white px-7 text-base font-semibold hover:bg-zinc-100">
                            {!! $waIcon !!} Chamar no WhatsApp
                        </a>
                    </div>
                </div>
                <dl class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 bg-white">
                    <div class="grid gap-1 p-5 sm:grid-cols-[7rem_1fr]">
                        <dt class="text-sm font-semibold text-zinc-500">Endereço</dt>
                        <dd class="font-semibold">
                            {{ $shop['address'] ?: $shop['city'] }}@if ($shop['address'])<br><span class="font-normal text-zinc-600">{{ $shop['city'] }}</span>@endif
                            @if ($mapsUrl)
                                <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="mt-2 block text-sm text-brand-dark hover:underline">Abrir no Google Maps →</a>
                            @endif
                        </dd>
                    </div>
                    <div class="grid gap-1 p-5 sm:grid-cols-[7rem_1fr]">
                        <dt class="text-sm font-semibold text-zinc-500">Horário</dt>
                        <dd class="font-semibold">{{ $shop['hours'] }}</dd>
                    </div>
                    <div class="grid gap-1 p-5 sm:grid-cols-[7rem_1fr]">
                        <dt class="text-sm font-semibold text-zinc-500">WhatsApp</dt>
                        <dd class="text-lg font-bold"><a href="{{ $wa }}" target="_blank" rel="noopener" class="hover:text-brand-dark">{{ $shop['phone'] }}</a></dd>
                    </div>
                    <div class="grid gap-1 p-5 sm:grid-cols-[7rem_1fr]">
                        <dt class="text-sm font-semibold text-zinc-500">Instagram</dt>
                        <dd class="text-lg font-bold"><a href="{{ $instagramUrl }}" target="_blank" rel="noopener" class="hover:text-brand-dark">{{ $shop['instagram'] }}</a></dd>
                    </div>
                </dl>
            </div>
        </section>
    </main>

    <footer class="bg-ink py-10 text-sm text-zinc-400">
        <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 md:flex-row md:items-center md:justify-between">
            <img src="/images/pista1-logo.png" alt="{{ $shop['name'] }}" class="h-9 w-auto" width="113" height="45" loading="lazy">
            <p class="md:text-right">
                © {{ date('Y') }} {{ $shop['name'] }}@if ($shop['document']) · CNPJ {{ $shop['document'] }}@endif
                <br>{{ $shop['address'] ? explode(' - CEP', $shop['address'])[0].' · ' : '' }}{{ $shop['city'] }}
            </p>
        </div>
    </footer>

    {{-- Barra de ações no celular --}}
    <div class="fixed inset-x-0 bottom-0 z-50 grid grid-cols-2 gap-2 border-t border-zinc-200 bg-white/95 p-2 backdrop-blur md:hidden">
        <a href="{{ route('agendar') }}" class="inline-flex h-12 items-center justify-center rounded-md bg-brand-dark text-base font-bold text-white">Agendar horário</a>
        <a href="{{ $wa }}" target="_blank" rel="noopener" class="inline-flex h-12 items-center justify-center gap-2 rounded-md bg-[#16a34a] text-base font-bold text-white">{!! $waIcon !!} WhatsApp</a>
    </div>
</body>
</html>
