@extends('layouts.site')

@section('title', 'Agendar atendimento')

@section('content')
    @if (! empty($done))
        <div class="rounded-lg border border-green-300 bg-white p-8 text-center shadow-sm">
            <p class="mx-auto grid size-14 place-items-center rounded-full bg-green-100 text-3xl text-green-700">✓</p>
            <h1 class="mt-4 text-2xl font-black tracking-tight">{{ session('reservado') ? 'Horário reservado!' : 'Pedido recebido!' }}</h1>
            @if (session('reservado'))
                <p class="mt-3 inline-block rounded-md bg-zinc-100 px-4 py-2 text-lg font-bold">{{ session('reservado') }}</p>
            @endif
            @if (session('confirmar'))
                <p class="mt-4 font-semibold">Falta só um passo: confirme pelo WhatsApp para garantir seu horário.</p>
                <a href="{{ session('confirmar') }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex h-14 items-center gap-2 rounded-md bg-[#16a34a] px-6 text-lg font-bold text-white">Confirmar pelo WhatsApp</a>
            @endif
            @unless (session('confirmar'))
                <p class="mt-2 text-zinc-600">Vamos confirmar pelo WhatsApp em breve.</p>
            @endunless
            <a href="{{ route('site') }}" class="mt-6 inline-flex h-12 items-center rounded-md bg-ink px-6 font-semibold text-white">Voltar ao site</a>
        </div>
    @else
        <h1 class="text-3xl font-black tracking-tight">Agendar atendimento</h1>
        <p class="mt-2 text-zinc-600">Preencha os dados, escolha um horário livre e confirmamos pelo WhatsApp.</p>

        @if ($errors->any())
            <div class="mt-6 rounded-md border border-red-300 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <p class="font-bold">Confira os campos:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->all() as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="agendar" method="POST" action="{{ route('agendar.submit') }}" class="mt-6 grid gap-5 rounded-lg border border-zinc-200 bg-white p-5 shadow-sm md:p-7">
            @csrf
            <input type="hidden" name="_t" value="{{ $stamp }}">
            {{-- campo invisível: só robôs preenchem --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label>Site <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <label class="grid gap-1.5">
                    <span class="text-sm font-semibold">Seu nome *</span>
                    <input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name" class="h-12 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none">
                </label>
                <label class="grid gap-1.5">
                    <span class="text-sm font-semibold">WhatsApp *</span>
                    <input name="phone" value="{{ old('phone') }}" required inputmode="tel" autocomplete="tel" class="h-12 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none">
                </label>
                <label class="grid gap-1.5">
                    <span class="text-sm font-semibold">Marca</span>
                    <select id="marca" name="brand" class="h-12 w-full min-w-0 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none bg-white">
                        <option value="">Escolha…</option>
                        @php($pop = $brands->where('rank', '<', 999))
                        @if ($pop->isNotEmpty())
                            <optgroup label="Mais comuns">
                                @foreach ($pop as $b)
                                    <option value="{{ $b->name }}" @selected(old('brand') === $b->name)>{{ $b->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        <optgroup label="Todas">
                            @foreach ($brands->where('rank', 999) as $b)
                                <option value="{{ $b->name }}" @selected(old('brand') === $b->name)>{{ $b->name }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </label>
                <label class="grid gap-1.5">
                    <span class="text-sm font-semibold">Modelo</span>
                    <input id="modelo" name="vehicle" list="modelos" value="{{ old('vehicle') }}" maxlength="120" autocomplete="off" class="h-12 w-full min-w-0 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none">
                    <datalist id="modelos"></datalist>
                </label>
                <div class="grid min-w-0 grid-cols-[88px_minmax(0,1fr)] gap-2">
                    <label class="grid gap-1.5">
                        <span class="text-sm font-semibold">Ano</span>
                        <input name="year" value="{{ old('year') }}" maxlength="9" inputmode="numeric" class="h-12 w-full min-w-0 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none">
                    </label>
                    <label class="grid gap-1.5">
                        <span class="text-sm font-semibold">Cor</span>
                        <input name="color" value="{{ old('color') }}" maxlength="30" class="h-12 w-full min-w-0 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none">
                    </label>
                </div>
                <label class="grid gap-1.5">
                    <span class="text-sm font-semibold">Placa</span>
                    <input name="plate" value="{{ old('plate') }}" maxlength="8" class="h-12 w-full min-w-0 rounded-md border border-zinc-300 px-3 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none font-mono tracking-widest uppercase">
                </label>
            </div>



            {{-- Agenda: o cliente escolhe o tipo, o dia e um horário livre --}}
            <fieldset class="grid gap-1.5">
                <legend class="mb-1.5 text-sm font-semibold">O que você precisa? *</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    <label class="flex cursor-pointer flex-col rounded-md border border-zinc-300 px-4 py-3 has-[:checked]:border-zinc-900 has-[:checked]:bg-zinc-900 has-[:checked]:text-white">
                        <input type="radio" name="booking_kind" value="orcamento" class="sr-only" @checked(old('booking_kind', 'orcamento') === 'orcamento')>
                        <span class="font-bold">Orçamento</span>
                        <span class="text-sm opacity-80">Você já sabe o que precisa e quer saber o valor (cerca de 30 min).</span>
                    </label>
                    <label class="flex cursor-pointer flex-col rounded-md border border-zinc-300 px-4 py-3 has-[:checked]:border-zinc-900 has-[:checked]:bg-zinc-900 has-[:checked]:text-white">
                        <input type="radio" name="booking_kind" value="diagnostico" class="sr-only" @checked(old('booking_kind') === 'diagnostico')>
                        <span class="font-bold">Diagnóstico</span>
                        <span class="text-sm opacity-80">Para achar um defeito: scanner e testes, em até 1 hora.@if (! empty($diagLabel)) <b class="block">{{ $diagLabel }}</b>@else Serviço cobrado.@endif</span>
                    </label>
                    <label class="flex cursor-pointer flex-col rounded-md border border-zinc-300 px-4 py-3 has-[:checked]:border-zinc-900 has-[:checked]:bg-zinc-900 has-[:checked]:text-white">
                        <input type="radio" name="booking_kind" value="servico" class="sr-only" @checked(old('booking_kind') === 'servico')>
                        <span class="font-bold">Serviço</span>
                        <span class="text-sm opacity-80">Revisão, troca de óleo ou conserto já combinado (o carro fica na oficina).</span>
                    </label>
                </div>
            </fieldset>

            <div class="grid gap-1.5">
                <span class="text-sm font-semibold">Escolha o dia *</span>
                <div id="dias" class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1" role="radiogroup" aria-label="Dia"></div>
            </div>
            <div class="grid gap-1.5">
                <span class="text-sm font-semibold">Escolha o horário *</span>
                <div id="horas" class="grid grid-cols-4 gap-2 sm:grid-cols-6" role="radiogroup" aria-label="Horário"></div>
                <p id="horas-info" class="text-sm text-zinc-500">Escolha um dia para ver os horários livres.</p>
                <input type="hidden" name="preferred_at" id="preferred_at" value="{{ old('preferred_at') }}">
            </div>
            <script type="application/json" id="agenda-livre" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">@json($agenda ?? [])</script>

            <label class="grid gap-1.5">
                <span class="text-sm font-semibold">Descreva o problema ou o serviço *</span>
                <textarea name="complaint" required rows="5" maxlength="3000" class="rounded-md border border-zinc-300 px-3 py-2.5 text-base focus:border-brand-dark focus:ring-2 focus:ring-brand/20 focus:outline-none">{{ old('complaint') }}</textarea>
            </label>

            <label class="flex items-start gap-3 text-sm text-zinc-700">
                <input type="checkbox" name="consent" value="1" required class="mt-0.5 size-5 accent-[#d42a2a]" @checked(old('consent'))>
                <span>Autorizo a {{ $shop['name'] }} a usar estes dados para entrar em contato comigo sobre este atendimento.</span>
            </label>

            <button id="enviar" type="submit" class="h-14 rounded-md bg-brand-dark text-base font-bold text-white hover:bg-brand disabled:opacity-60">Enviar pedido</button>
        </form>

        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (() => {
                const form = document.getElementById('agendar');
                const btn = document.getElementById('enviar');
                // agenda: dias e horários livres vindos do sistema
                const agenda = JSON.parse(document.getElementById('agenda-livre').textContent || '{}');
                const dias = document.getElementById('dias');
                const horas = document.getElementById('horas');
                const horasInfo = document.getElementById('horas-info');
                const escolhido = document.getElementById('preferred_at');
                const semana = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
                const tipo = () => (form.querySelector('input[name=booking_kind]:checked') || {}).value || 'orcamento';
                let dia = (escolhido.value || '').slice(0, 10);
                const botao = (cls, html) => Object.assign(document.createElement('button'), { type: 'button', className: cls, innerHTML: html });
                const base = 'rounded-md border text-center font-semibold ';
                const desenharHoras = () => {
                    horas.innerHTML = '';
                    const d = (agenda[tipo()] || []).find((x) => x.date === dia);
                    if (!d) { horasInfo.textContent = 'Escolha um dia para ver os horários livres.'; return; }
                    if (!d.times.length) { horasInfo.textContent = d.status === 'fechado' ? 'Não atendemos neste dia. Escolha outro.' : 'Este dia já está lotado. Escolha outro.'; return; }
                    horasInfo.textContent = '';
                    d.times.forEach((t) => {
                        const v = d.date + ' ' + t;
                        const b = botao(base + 'h-11 ' + (escolhido.value === v ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white'), t);
                        b.setAttribute('role', 'radio'); b.setAttribute('aria-checked', escolhido.value === v ? 'true' : 'false');
                        b.addEventListener('click', () => { escolhido.value = v; desenharHoras(); });
                        horas.append(b);
                    });
                };
                const desenharDias = () => {
                    dias.innerHTML = '';
                    (agenda[tipo()] || []).forEach((d) => {
                        const dt = new Date(d.date + 'T12:00:00');
                        const livre = d.times.length > 0;
                        const sel = d.date === dia;
                        const b = botao(base + 'flex h-16 w-16 shrink-0 flex-col items-center justify-center text-sm ' + (sel ? 'border-zinc-900 bg-zinc-900 text-white' : livre ? 'border-zinc-300 bg-white' : 'border-zinc-200 bg-zinc-100 text-zinc-400'),
                            '<span class="text-xs font-normal">' + semana[dt.getDay()] + '</span><span>' + String(dt.getDate()).padStart(2, '0') + '/' + String(dt.getMonth() + 1).padStart(2, '0') + '</span>' + (livre ? '' : '<span class="text-[10px] font-normal">' + (d.status === 'fechado' ? 'fechado' : 'lotado') + '</span>'));
                        b.setAttribute('role', 'radio'); b.setAttribute('aria-checked', sel ? 'true' : 'false');
                        b.addEventListener('click', () => { dia = d.date; if (!escolhido.value.startsWith(dia)) escolhido.value = ''; desenharDias(); desenharHoras(); });
                        dias.append(b);
                    });
                    if (!(agenda[tipo()] || []).length) horasInfo.textContent = 'Agenda sem horários no momento. Chame a gente no WhatsApp.';
                };
                form.querySelectorAll('input[name=booking_kind]').forEach((r) => r.addEventListener('change', () => { escolhido.value = ''; desenharDias(); desenharHoras(); }));
                // revisão/preventiva costumam ser serviço; o cliente pode trocar
                form.querySelectorAll('input[name=service_type]').forEach((r) => r.addEventListener('change', () => {
                    const k = ['revisao', 'preventiva'].includes(r.value) ? 'servico' : 'orcamento';
                    const alvo = form.querySelector('input[name=booking_kind][value=' + k + ']');
                    if (alvo && !alvo.checked) { alvo.checked = true; alvo.dispatchEvent(new Event('change')); }
                }));
                desenharDias(); desenharHoras();
                form.addEventListener('submit', (e) => {
                    if (!escolhido.value) { e.preventDefault(); horasInfo.textContent = 'Escolha o dia e o horário.'; horasInfo.className = 'text-sm font-semibold text-red-700'; dias.scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
                    btn.disabled = true; btn.textContent = 'Enviando…';
                });
                // modelos da marca escolhida (catálogo FIPE)
                const marca = document.getElementById('marca');
                const lista = document.getElementById('modelos');
                const carregar = async () => {
                    lista.innerHTML = '';
                    if (!marca.value) return;
                    try {
                        const r = await fetch(@json(route('agendar.modelos', [], false)) + '?marca=' + encodeURIComponent(marca.value), { headers: { Accept: 'application/json' } });
                        const nomes = r.ok ? await r.json() : [];
                        lista.append(...nomes.map((n) => Object.assign(document.createElement('option'), { value: n })));
                    } catch (e) {}
                };
                marca.addEventListener('change', () => { document.getElementById('modelo').value = ''; carregar(); });
                carregar();
            })();
        </script>
    @endif
@endsection
