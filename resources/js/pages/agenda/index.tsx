/**
 * Agenda de horários: calendário do mês (vagas de serviço e de orçamento de cada dia) e a lista
 * de horários do dia escolhido, com os agendados e os horários livres.
 * Balcão/sócio agendam, fecham e reabrem dias; só o sócio muda as regras.
 */
import { ask } from '@/components/ask-dialog';
import { Block, ConfirmTag, Field, OriginTag, Placa, Situacao, Tool, VoltaTag, selectCls } from '@/components/erp';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { BOOKING_KIND, plate, time } from '@/lib/os';
import { cn } from '@/lib/utils';
import type { OsCard, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarX, ChevronLeft, ChevronRight, Plus, Settings2 } from 'lucide-react';
import { useState } from 'react';

type Count = { used: number; cap: number; closed: boolean };
type DaySummary = {
    date: string;
    weekday: number;
    closed: 'tudo' | 'servico' | 'orcamento' | null;
    reason: string | null;
    blocked: boolean;
    holiday?: string | null;
    opened?: boolean;
    service: Count;
    diag: Count;
    quote: Count;
};
type Slot = { time: string; kind: 'orcamento' | 'diagnostico' | 'servico'; used: number; free: number };
type DayDetail = DaySummary & { slots: Slot[] };
type Rules = {
    days: number[];
    lunch_start: string;
    lunch_end: string;
    quote_start: string;
    quote_end: string;
    quote_minutes: number;
    quote_parallel: number;
    service_per_day: number;
    service_start: string;
    service_end: string;
    site_min_days: number;
    site_max_days: number;
    diag_price: number;
    diag_mode: 'fixo' | 'hora';
    diag_start: string;
    diag_end: string;
    diag_minutes: number;
    diag_parallel: number;
};
interface Props {
    month: string;
    days: DaySummary[];
    day: DayDetail;
    orders: OsCard[];
    rules: Rules | null;
    lunch: [string, string];
}

const WEEK = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
const WEEK_LONG = ['', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

const pad = (n: number) => String(n).padStart(2, '0');
const isoToday = () => {
    const d = new Date();
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
};
const br = (iso: string) => iso.split('-').reverse().join('/');
const hhmm = (iso: string | null) => time(iso) || '—';

/** verde = livre · âmbar = quase cheio · vermelho = lotado · cinza = fechado */
const level = (c: Count) =>
    c.closed || c.cap === 0
        ? 'text-zinc-400'
        : c.used >= c.cap
          ? 'text-[#b51f1f]'
          : c.used / c.cap >= 0.7
            ? 'text-amber-700 dark:text-amber-400'
            : 'text-green-700 dark:text-green-400';
const dot = (c: Count) =>
    c.closed || c.cap === 0 ? 'bg-zinc-300' : c.used >= c.cap ? 'bg-[#d42a2a]' : c.used / c.cap >= 0.7 ? 'bg-amber-500' : 'bg-green-600';
const countText = (c: Count) => (c.closed ? 'fechado' : `${c.used}/${c.cap}`);

export default function AgendaHorarios({ month, days, day, orders, rules, lunch }: Props) {
    const { auth } = usePage<SharedData>().props;
    const sensitive = auth.can.sensitive;
    const [rulesOpen, setRulesOpen] = useState(false);
    const today = isoToday();

    const [y, m] = month.split('-').map(Number);
    const shift = (delta: number) => {
        const d = new Date(y, m - 1 + delta, 1);
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
    };
    const go = (params: Record<string, string>) => router.get(route('agenda.index'), params, { preserveScroll: true, preserveState: true });

    const lead = days.length ? days[0].weekday - 1 : 0;
    const dayPast = day.date < today;
    const weekdayClosed = day.closed === 'tudo' && !day.blocked;

    // linhas do dia: os agendados e os horários livres, na ordem do relógio
    type Row = { key: string; at: string; os?: OsCard; free?: Slot; lunch?: boolean };
    const rows = (
        [
            ...orders.map((os) => ({ key: `os-${os.id}-${os.volta ? 'v' : 'a'}`, at: hhmm(os.agenda_at ?? os.scheduled_at), os })),
            ...(sensitive && !dayPast
                ? day.slots
                      .filter((s) => s.free > 0 && `${day.date} ${s.time}` > `${today} ${new Date().toTimeString().slice(0, 5)}`)
                      .map((s) => ({ key: `livre-${s.kind}-${s.time}`, at: s.time, free: s }))
                : []),
            ...(day.closed !== 'tudo' && lunch[0] < lunch[1] ? [{ key: 'almoco', at: lunch[0], lunch: true }] : []),
        ] as Row[]
    ).sort((a, b) => a.at.localeCompare(b.at) || (a.os ? -1 : b.os ? 1 : 0));

    const closeDay = async (scope: 'tudo' | 'servico') => {
        const what = scope === 'tudo' ? 'Fechar o dia todo' : 'Fechar o dia para serviços (orçamentos continuam)';
        const ok = await ask(`${what} em ${br(day.date)}? O site e o bot deixam de oferecer esses horários.`, { okLabel: 'Fechar' });
        if (ok) router.post(route('agenda.close'), { date: day.date, scope }, { preserveScroll: true });
    };
    const reopen = () => router.delete(route('agenda.reopen'), { data: { date: day.date }, preserveScroll: true });
    const newAt = (s?: Slot) => route('os.create', { data: day.date, ...(s ? { hora: s.time, tipo: s.kind } : {}) });

    return (
        <AppLayout
            title={`Agenda de horários · ${MONTHS[m - 1]} de ${y}`}
            code="ATD030"
            toolbar={
                <>
                    <Tool icon={<ChevronLeft />} label="Mês anterior" onClick={() => go({ mes: shift(-1) })} />
                    <Tool label="Hoje" onClick={() => go({})} />
                    <Tool icon={<ChevronRight />} label="Próximo mês" onClick={() => go({ mes: shift(1) })} />
                    {sensitive && <Tool primary icon={<Plus />} label="Agendar" href={newAt()} />}
                    {rules && <Tool icon={<Settings2 />} label="Regras da agenda" onClick={() => setRulesOpen(true)} />}
                </>
            }
        >
            <Head title="Agenda de horários" />
            <div className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
                {/* calendário do mês */}
                <Block
                    title="Calendário"
                    bodyClassName="p-2 md:p-2"
                    actions={<span className="hidden text-[11px] text-zinc-500 sm:inline">S = serviços · D = diagnósticos · O = orçamentos</span>}
                >
                    <div className="grid grid-cols-7 gap-1">
                        {WEEK.map((w) => (
                            <div key={w} className="py-1 text-center text-[11px] font-semibold text-zinc-500 uppercase">
                                {w}
                            </div>
                        ))}
                        {Array.from({ length: lead }, (_, i) => (
                            <div key={`v${i}`} />
                        ))}
                        {days.map((d) => {
                            const sel = d.date === day.date;
                            const closed = d.closed === 'tudo';
                            return (
                                <button
                                    key={d.date}
                                    type="button"
                                    onClick={() => go({ mes: month, dia: d.date })}
                                    aria-pressed={sel}
                                    className={cn(
                                        'flex min-h-14 flex-col items-start rounded-[3px] border px-1.5 py-1 text-left text-[11px] leading-tight md:min-h-16',
                                        sel
                                            ? 'border-zinc-900 ring-1 ring-zinc-900 dark:border-zinc-100 dark:ring-zinc-100'
                                            : 'border-[#e1e4e8] dark:border-zinc-800',
                                        closed ? 'bg-zinc-100 text-zinc-400 dark:bg-zinc-800/60' : 'bg-card',
                                        d.date < today && !sel && 'opacity-55',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'text-[13px] font-bold tabular-nums',
                                            d.date === today && 'rounded-[2px] bg-[#d42a2a] px-1 text-white',
                                        )}
                                    >
                                        {Number(d.date.slice(8))}
                                    </span>
                                    {closed ? (
                                        <span className="mt-auto hidden sm:block">fechado</span>
                                    ) : (
                                        <>
                                            {/* celular: só as bolinhas; computador: os números */}
                                            <span className="mt-auto flex gap-1 sm:hidden">
                                                <i className={cn('size-2 rounded-full', dot(d.service))} />
                                                <i className={cn('size-2 rounded-full', dot(d.diag))} />
                                                <i className={cn('size-2 rounded-full', dot(d.quote))} />
                                            </span>
                                            <span className={cn('hidden font-semibold tabular-nums sm:block', level(d.service))}>
                                                S {countText(d.service)}
                                            </span>
                                            <span className={cn('hidden font-semibold tabular-nums sm:block', level(d.diag))}>
                                                D {countText(d.diag)}
                                            </span>
                                            <span className={cn('hidden font-semibold tabular-nums sm:block', level(d.quote))}>
                                                O {countText(d.quote)}
                                            </span>
                                        </>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                    <p className="mt-2 flex flex-wrap gap-x-3 gap-y-1 px-1 text-[11px] text-zinc-500">
                        <span className="text-green-700">● livre</span>
                        <span className="text-amber-700">● quase cheio</span>
                        <span className="text-[#b51f1f]">● lotado</span>
                        <span>● fechado</span>
                    </p>
                </Block>

                {/* horários do dia */}
                <Block
                    title={`${WEEK_LONG[day.weekday]}, ${br(day.date)}`}
                    bodyClassName="p-0"
                    actions={
                        sensitive && !dayPast ? (
                            day.blocked ? (
                                <button
                                    type="button"
                                    onClick={reopen}
                                    className="inline-flex h-9 items-center gap-1 rounded-[3px] border border-[#c9cdd3] bg-white px-2 text-[12px] font-semibold md:h-7 dark:bg-zinc-900"
                                >
                                    <CalendarCheck className="size-3.5" /> Reabrir dia
                                </button>
                            ) : day.holiday && day.closed === 'tudo' ? (
                                <button
                                    type="button"
                                    onClick={reopen}
                                    className="inline-flex h-9 items-center gap-1 rounded-[3px] border border-[#c9cdd3] bg-white px-2 text-[12px] font-semibold md:h-7 dark:bg-zinc-900"
                                >
                                    <CalendarCheck className="size-3.5" /> Abrir neste feriado
                                </button>
                            ) : weekdayClosed ? null : (
                                <>
                                    {!day.service.closed && (
                                        <button
                                            type="button"
                                            onClick={() => closeDay('servico')}
                                            className="inline-flex h-9 items-center gap-1 rounded-[3px] border border-[#c9cdd3] bg-white px-2 text-[12px] font-semibold md:h-7 dark:bg-zinc-900"
                                        >
                                            <CalendarX className="size-3.5" /> Fechar p/ serviços
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => closeDay('tudo')}
                                        className="inline-flex h-9 items-center gap-1 rounded-[3px] border border-[#c9cdd3] bg-white px-2 text-[12px] font-semibold text-[#b51f1f] md:h-7 dark:bg-zinc-900"
                                    >
                                        <CalendarX className="size-3.5" /> Fechar o dia
                                    </button>
                                </>
                            )
                        ) : undefined
                    }
                >
                    <div className="flex flex-wrap items-center gap-2 border-b border-[#eceef1] px-3 py-2 text-[12px] dark:border-zinc-800">
                        {day.closed === 'tudo' ? (
                            <b className="text-[#b51f1f]">Fechado{day.reason ? `: ${day.reason}` : ''}</b>
                        ) : (
                            <>
                                <span className={cn('rounded-[3px] border px-2 py-0.5 font-semibold', level(day.service))}>
                                    Serviços {day.service.closed ? 'fechado' : `${day.service.used} de ${day.service.cap}`}
                                    {!day.service.closed && day.service.used >= day.service.cap && ' · lotado'}
                                </span>
                                <span className={cn('rounded-[3px] border px-2 py-0.5 font-semibold', level(day.diag))}>
                                    Diagnósticos {day.diag.closed ? 'fechado' : `${day.diag.used} de ${day.diag.cap}`}
                                </span>
                                <span className={cn('rounded-[3px] border px-2 py-0.5 font-semibold', level(day.quote))}>
                                    Orçamentos {day.quote.closed ? 'fechado' : `${day.quote.used} de ${day.quote.cap}`}
                                </span>
                                {day.blocked && day.closed && <span className="text-zinc-500">({day.reason || 'fechado na agenda'})</span>}
                            </>
                        )}
                    </div>

                    {rows.length === 0 ? (
                        <p className="px-3 py-6 text-center text-[13px] text-zinc-500">
                            {day.closed === 'tudo'
                                ? 'Sem atendimento neste dia.'
                                : dayPast
                                  ? 'Nenhum agendamento neste dia.'
                                  : 'Nenhum horário livre.'}
                        </p>
                    ) : (
                        <ul className="divide-y divide-[#eceef1] dark:divide-zinc-800">
                            {rows.map((r) =>
                                r.lunch ? (
                                    <li
                                        key={r.key}
                                        className="flex items-center gap-3 bg-zinc-50 px-3 py-1.5 text-[12px] text-zinc-500 dark:bg-zinc-900/60"
                                    >
                                        <b className="w-11 tabular-nums">{lunch[0]}</b> Almoço · sem atendimento até {lunch[1]}
                                    </li>
                                ) : r.os ? (
                                    <li key={r.key}>
                                        <Link
                                            href={route('os.show', r.os.id)}
                                            className="flex items-center gap-3 px-3 py-2 hover:bg-zinc-50 md:py-1.5 dark:hover:bg-zinc-800/60"
                                        >
                                            <b className="w-11 shrink-0 text-[13px] tabular-nums">{r.at}</b>
                                            <KindTag kind={r.os.volta ? 'servico' : (r.os.booking_kind ?? 'orcamento')} />
                                            <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-0.5 text-[13px]">
                                                {r.os.vehicle?.plate && <Placa value={plate(r.os.vehicle.plate)} />}
                                                <span className="truncate font-semibold">{r.os.vehicle?.title || 'Carro'}</span>
                                                <span className="text-zinc-600">· {r.os.client?.name ?? 'Cliente'}</span>
                                                <OriginTag origin={r.os.origin} />
                                                <ConfirmTag os={r.os} />
                                                {r.os.volta && <VoltaTag />}
                                            </span>
                                            <Situacao status={r.os.status} short className="hidden sm:inline-flex" />
                                        </Link>
                                    </li>
                                ) : (
                                    <li key={r.key} className="flex items-center gap-3 px-3 py-1.5 text-[12px]">
                                        <b className="w-11 shrink-0 text-[13px] text-zinc-500 tabular-nums">{r.at}</b>
                                        <span className="text-green-700 dark:text-green-400">livre</span>
                                        <span className="flex-1 text-zinc-500">
                                            {BOOKING_KIND[r.free!.kind].toLowerCase()}
                                            {r.free!.free > 1 ? ` · ${r.free!.free} vagas` : ''}
                                        </span>
                                        <Link
                                            href={newAt(r.free)}
                                            className="inline-flex h-9 items-center rounded-[3px] border border-[#c9cdd3] bg-white px-2.5 text-[12px] font-semibold md:h-7 dark:bg-zinc-900"
                                        >
                                            Agendar
                                        </Link>
                                    </li>
                                ),
                            )}
                        </ul>
                    )}
                </Block>
            </div>

            {rules && <RulesDialog open={rulesOpen} onClose={() => setRulesOpen(false)} rules={rules} />}
        </AppLayout>
    );
}

function KindTag({ kind }: { kind: 'orcamento' | 'diagnostico' | 'servico' }) {
    return (
        <span
            className={cn(
                'w-[4.5rem] shrink-0 rounded-[3px] px-1.5 py-0.5 text-center text-[11px] font-semibold',
                kind === 'servico'
                    ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                    : kind === 'diagnostico'
                      ? 'bg-zinc-600 text-white dark:bg-zinc-300 dark:text-zinc-900'
                      : 'bg-zinc-100 text-zinc-800 ring-1 ring-zinc-300 ring-inset dark:bg-zinc-800 dark:text-zinc-100',
            )}
        >
            {BOOKING_KIND[kind]}
        </span>
    );
}

/** Regras da agenda (só sócio). */
function RulesDialog({ open, onClose, rules }: { open: boolean; onClose: () => void; rules: Rules }) {
    const { data, setData, put, processing, errors } = useForm<Rules>(rules);
    const err = errors as Record<string, string>;
    const num = (k: keyof Rules) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setData(k, Number(e.target.value) as never);
    const txt = (k: keyof Rules) => (e: React.ChangeEvent<HTMLInputElement>) => setData(k, e.target.value as never);

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto rounded-[4px] sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Regras da agenda</DialogTitle>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        put(route('agenda.rules'), { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <fieldset className="grid gap-1.5">
                        <legend className="mb-1 text-[11px] font-semibold tracking-wide text-zinc-600 uppercase">Dias de atendimento</legend>
                        <div className="grid grid-cols-7 gap-1">
                            {WEEK.map((w, i) => {
                                const n = i + 1;
                                const on = data.days.includes(n);
                                return (
                                    <button
                                        key={w}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() => setData('days', on ? data.days.filter((x) => x !== n) : [...data.days, n].sort())}
                                        className={cn(
                                            'h-10 rounded-[3px] border text-[12px] font-semibold md:h-8',
                                            on
                                                ? 'border-zinc-900 bg-zinc-900 text-white'
                                                : 'border-[#c9cdd3] bg-white text-zinc-500 dark:bg-zinc-900',
                                        )}
                                    >
                                        {w}
                                    </button>
                                );
                            })}
                        </div>
                    </fieldset>

                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-[11px] font-semibold tracking-wide text-zinc-600 uppercase">Orçamentos (rápidos)</legend>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <Field label="Das" error={err.quote_start}>
                                <Input type="time" value={data.quote_start} onChange={txt('quote_start')} />
                            </Field>
                            <Field label="Até" error={err.quote_end}>
                                <Input type="time" value={data.quote_end} onChange={txt('quote_end')} />
                            </Field>
                            <Field label="Cada um leva">
                                <select className={selectCls} value={data.quote_minutes} onChange={num('quote_minutes')}>
                                    {[15, 20, 30, 40, 45, 60, 90, 120].map((v) => (
                                        <option key={v} value={v}>
                                            {v} min
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Ao mesmo tempo">
                                <Input type="number" min={1} max={10} value={data.quote_parallel} onChange={num('quote_parallel')} />
                            </Field>
                        </div>
                    </fieldset>

                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-[11px] font-semibold tracking-wide text-zinc-600 uppercase">Serviços (o carro fica)</legend>
                        <div className="grid grid-cols-3 gap-2">
                            <Field label="Vagas por dia" error={err.service_per_day}>
                                <Input type="number" min={0} max={30} value={data.service_per_day} onChange={num('service_per_day')} />
                            </Field>
                            <Field label="Chegada a partir de" error={err.service_start}>
                                <Input type="time" value={data.service_start} onChange={txt('service_start')} />
                            </Field>
                            <Field label="Última chegada" error={err.service_end}>
                                <Input type="time" value={data.service_end} onChange={txt('service_end')} />
                            </Field>
                        </div>
                    </fieldset>

                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <Field label="Almoço das" error={err.lunch_start}>
                            <Input type="time" value={data.lunch_start} onChange={txt('lunch_start')} />
                        </Field>
                        <Field label="Até" error={err.lunch_end}>
                            <Input type="time" value={data.lunch_end} onChange={txt('lunch_end')} />
                        </Field>
                        <Field label="Site: a partir de" error={err.site_min_days}>
                            <select className={selectCls} value={data.site_min_days} onChange={num('site_min_days')}>
                                <option value={0}>hoje</option>
                                <option value={1}>amanhã</option>
                                {[2, 3, 7].map((v) => (
                                    <option key={v} value={v}>
                                        {v} dias
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Site: até" error={err.site_max_days}>
                            <select className={selectCls} value={data.site_max_days} onChange={num('site_max_days')}>
                                {[7, 15, 30, 45, 60, 90].map((v) => (
                                    <option key={v} value={v}>
                                        {v} dias
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-[11px] font-semibold tracking-wide text-zinc-600 uppercase">
                            Diagnóstico (cobrado, horários próprios)
                        </legend>
                        <div className="grid grid-cols-2 gap-2">
                            <Field label="Valor (R$)" error={err.diag_price}>
                                <Input type="number" min={0} step="0.01" value={data.diag_price} onChange={num('diag_price')} />
                            </Field>
                            <Field label="Cobrança">
                                <select
                                    className={selectCls}
                                    value={data.diag_mode}
                                    onChange={(e) => setData('diag_mode', e.target.value as Rules['diag_mode'])}
                                >
                                    <option value="fixo">Valor fixo</option>
                                    <option value="hora">Por hora</option>
                                </select>
                            </Field>
                        </div>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <Field label="Das" error={err.diag_start}>
                                <Input type="time" value={data.diag_start} onChange={txt('diag_start')} />
                            </Field>
                            <Field label="Até" error={err.diag_end}>
                                <Input type="time" value={data.diag_end} onChange={txt('diag_end')} />
                            </Field>
                            <Field label="Cada um leva">
                                <select className={selectCls} value={data.diag_minutes} onChange={num('diag_minutes')}>
                                    {[30, 45, 60, 90, 120, 180].map((v) => (
                                        <option key={v} value={v}>
                                            {v >= 60 && v % 60 === 0 ? `${v / 60} h` : `${v} min`}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Ao mesmo tempo">
                                <Input type="number" min={1} max={10} value={data.diag_parallel} onChange={num('diag_parallel')} />
                            </Field>
                        </div>
                    </fieldset>

                    <p className="text-[12px] text-zinc-500">
                        O último orçamento começa a tempo de terminar no horário “Até”. O site e o bot só oferecem horários livres; o balcão pode
                        encaixar.
                    </p>
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={onClose}
                            className="h-10 rounded-[3px] border border-[#c9cdd3] px-4 text-[13px] font-semibold md:h-8"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="h-10 rounded-[3px] border border-[#c42525] bg-[#d42a2a] px-4 text-[13px] font-semibold text-white disabled:opacity-60 md:h-8"
                        >
                            Salvar regras
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
