/**
 * Escolha do horário na agenda (Nova OS, Remarcar e volta do carro): tipo (orçamento, diagnóstico ou serviço),
 * dia e um horário livre. Horário cheio ou fora da agenda só entra como "encaixe", com confirmação.
 * Com `fixedKind`, o tipo vem de fora (Nova OS: "O que o cliente precisa?"; volta do carro: serviço) e o seletor some.
 */
import { ask } from '@/components/ask-dialog';
import { Field } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { useEffect, useRef, useState } from 'react';

export type BookingKind = 'orcamento' | 'diagnostico' | 'servico';
export type AgendaChoice = { scheduled_at: string; booking_kind: BookingKind; encaixe: boolean };

type Slot = { time: string; free: number; past: boolean };
type DayInfo = {
    date: string;
    closed: 'tudo' | 'servico' | 'orcamento' | null;
    reason: string | null;
    service: { used: number; cap: number; closed: boolean };
    quote: { used: number; cap: number; closed: boolean };
    diag: { used: number; cap: number; closed: boolean };
    slots: Slot[];
};

const KINDS: { value: BookingKind; label: string }[] = [
    { value: 'orcamento', label: 'Orçamento' },
    { value: 'diagnostico', label: 'Diagnóstico' },
    { value: 'servico', label: 'Serviço' },
];

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export function AgendaPicker({
    initialDate = '',
    initialTime = '',
    initialKind = 'orcamento',
    fixedKind,
    ignoreOs,
    error,
    onChange,
}: {
    initialDate?: string;
    initialTime?: string;
    initialKind?: BookingKind;
    /** tipo definido fora do seletor; trocar o tipo limpa o horário escolhido (cada tipo tem os seus horários) */
    fixedKind?: BookingKind;
    ignoreOs?: number;
    error?: string;
    onChange: (v: AgendaChoice | null) => void;
}) {
    const [kind, setKind] = useState<BookingKind>(fixedKind ?? initialKind);
    const lastFixed = useRef(fixedKind);
    const [date, setDate] = useState(initialDate);
    const [time, setTime] = useState(initialTime);
    const [encaixe, setEncaixe] = useState(false);
    const [info, setInfo] = useState<DayInfo | null>(null);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (!fixedKind || fixedKind === lastFixed.current) return;
        lastFixed.current = fixedKind;
        setKind(fixedKind);
        setTime('');
        setEncaixe(false);
    }, [fixedKind]);

    // horários do dia escolhido
    useEffect(() => {
        if (!date) {
            setInfo(null);
            return;
        }
        let alive = true;
        setLoading(true);
        fetch(route('agenda.slots', { data: date, tipo: kind, ...(ignoreOs ? { ignorar: ignoreOs } : {}) }), {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((d: DayInfo | null) => alive && setInfo(d))
            .catch(() => alive && setInfo(null))
            .finally(() => alive && setLoading(false));
        return () => {
            alive = false;
        };
    }, [date, kind, ignoreOs]);

    useEffect(() => {
        onChange(date && time ? { scheduled_at: `${date}T${time}`, booking_kind: kind, encaixe } : null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [date, time, kind, encaixe]);

    const pick = async (s: Slot) => {
        if (s.past) return;
        if (s.free <= 0) {
            const ok = await ask(`O horário das ${s.time} já está cheio. Encaixar mesmo assim?`, { okLabel: 'Encaixar' });
            if (!ok) return;
            setEncaixe(true);
        } else {
            setEncaixe(false);
        }
        setTime(s.time);
    };

    const pickOther = async (t: string) => {
        if (!t) return;
        const slot = info?.slots.find((s) => s.time === t);
        if (slot && slot.free > 0 && !slot.past) {
            setEncaixe(false);
            setTime(t);
            return;
        }
        const ok = await ask(`${t} está fora dos horários livres da agenda. Encaixar mesmo assim?`, { okLabel: 'Encaixar' });
        if (ok) {
            setEncaixe(true);
            setTime(t);
        }
    };

    const closedForKind =
        info &&
        (info.closed === 'tudo' || (kind === 'servico' ? info.service.closed : kind === 'diagnostico' ? info.diag.closed : info.quote.closed));
    const level = (used: number, cap: number, closed: boolean) =>
        closed ? 'text-zinc-500' : used >= cap ? 'text-[#b51f1f]' : used / Math.max(cap, 1) >= 0.7 ? 'text-amber-700' : 'text-green-700';

    return (
        <div className="grid gap-2.5">
            <div className={cn('grid gap-2.5', fixedKind ? 'sm:grid-cols-[minmax(0,12rem)]' : 'sm:grid-cols-[auto_minmax(0,12rem)]')}>
                {!fixedKind && (
                    <Field label="Tipo de agendamento" group>
                        <div className="grid grid-cols-3 overflow-hidden rounded-[3px] border border-[#b9bec6]">
                            {KINDS.map((k) => (
                                <button
                                    key={k.value}
                                    type="button"
                                    onClick={() => {
                                        setKind(k.value);
                                        setTime('');
                                        setEncaixe(false);
                                    }}
                                    className={cn(
                                        'h-11 border-r border-[#d7dade] px-3 text-[13px] font-semibold last:border-r-0 md:h-9',
                                        kind === k.value ? 'bg-zinc-900 text-white' : 'bg-card',
                                    )}
                                >
                                    {k.label}
                                </button>
                            ))}
                        </div>
                    </Field>
                )}
                <Field label="Dia">
                    <Input
                        type="date"
                        min={today()}
                        value={date}
                        onChange={(e) => {
                            setDate(e.target.value);
                            setTime('');
                            setEncaixe(false);
                        }}
                    />
                </Field>
            </div>

            {date && (
                <div className="grid gap-2 rounded-[3px] border border-[#d7dade] p-2.5">
                    {loading && !info && <p className="text-[12px] text-zinc-500">Carregando horários…</p>}
                    {info && (
                        <p className="flex flex-wrap gap-x-3 gap-y-1 text-[12px]">
                            {info.closed === 'tudo' ? (
                                <b className="text-[#b51f1f]">Fechado{info.reason ? `: ${info.reason}` : ''}</b>
                            ) : (
                                <>
                                    <span className={level(info.service.used, info.service.cap, info.service.closed)}>
                                        Serviços: {info.service.closed ? 'fechado' : `${info.service.used} de ${info.service.cap}`}
                                    </span>
                                    <span className={level(info.diag.used, info.diag.cap, info.diag.closed)}>
                                        Diagnósticos: {info.diag.closed ? 'fechado' : `${info.diag.used} de ${info.diag.cap}`}
                                    </span>
                                    <span className={level(info.quote.used, info.quote.cap, info.quote.closed)}>
                                        Orçamentos: {info.quote.closed ? 'fechado' : `${info.quote.used} de ${info.quote.cap}`}
                                    </span>
                                </>
                            )}
                        </p>
                    )}
                    {info && !closedForKind && (
                        <div className="grid grid-cols-4 gap-1.5 sm:grid-cols-6 md:grid-cols-8">
                            {info.slots.map((s) => {
                                const sel = time === s.time;
                                const full = s.free <= 0;
                                return (
                                    <button
                                        key={s.time}
                                        type="button"
                                        disabled={s.past}
                                        onClick={() => pick(s)}
                                        title={s.past ? 'Já passou' : full ? 'Cheio: só como encaixe' : 'Livre'}
                                        className={cn(
                                            'h-11 rounded-[3px] border text-[13px] font-semibold tabular-nums md:h-8',
                                            sel
                                                ? 'border-zinc-900 bg-zinc-900 text-white'
                                                : s.past
                                                  ? 'border-[#e3e5e8] text-zinc-300'
                                                  : full
                                                    ? 'border-[#e3e5e8] bg-zinc-100 text-zinc-400 line-through'
                                                    : 'bg-card border-[#c9cdd3] hover:border-zinc-900',
                                        )}
                                    >
                                        {s.time}
                                    </button>
                                );
                            })}
                        </div>
                    )}
                    {info && closedForKind && (
                        <p className="text-[12px] text-zinc-600">
                            {info.closed === 'tudo'
                                ? 'A oficina não atende neste dia.'
                                : `Dia fechado para ${kind === 'servico' ? 'serviços' : kind === 'diagnostico' ? 'diagnósticos' : 'orçamentos'}.`}{' '}
                            Escolha outro dia ou faça um encaixe.
                        </p>
                    )}
                    <label className="flex flex-wrap items-center gap-2 text-[12px] text-zinc-600">
                        Encaixe em outro horário:
                        <Input type="time" className="h-9 w-28 md:h-7" step={300} onBlur={(e) => pickOther(e.target.value)} />
                    </label>
                    {time && (
                        <p className="text-[12px] font-semibold">
                            Escolhido: {date.split('-').reverse().join('/')} às {time} · {KINDS.find((k) => k.value === kind)?.label}
                            {encaixe && <span className="ml-1 text-amber-700">(encaixe)</span>}
                        </p>
                    )}
                </div>
            )}
            {error && <span className="text-[12px] font-medium text-red-600">{error}</span>}
        </div>
    );
}
