import { AgendaPicker, type AgendaChoice } from '@/components/agenda-picker';
import { ask, tell } from '@/components/ask-dialog';
import { CarDiagramEditor, CarDiagramSvg, DamageLegend } from '@/components/car-diagram';
import { Block, Field, Grid, OriginTag, Placa, ReadOnly, Since, Situacao, Tabs, Tool, selectCls, textareaCls, type Col } from '@/components/erp';
import { PhotoGallery, PhotoUpload } from '@/components/photo-gallery';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { VehiclePicker } from '@/components/vehicle-picker';
import AppLayout from '@/layouts/app-layout';
import {
    APPROVED_STATUSES,
    BOOKING_KIND,
    ENTRY_CHECKLIST,
    FLOW,
    FUEL,
    ORIGIN,
    PAYMENT,
    RETURN_STATUSES,
    SERVICE_TYPE,
    STATUS,
    WAITING_FOR,
    date,
    documentFmt,
    km,
    money,
    nextStep,
    phone,
    plate,
    whatsapp,
    workFor,
} from '@/lib/os';
import { REVISION_GROUPS, REVISION_TOTAL, REVISION_VALUES, type RevisionValue } from '@/lib/revisao';
import { cn } from '@/lib/utils';
import type { Damage, OsEvent, OsFull, OsItem, OsStatus, SharedData } from '@/types';
import { Head, router, useForm, usePage, usePoll } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarClock,
    Check,
    ChevronDown,
    CircleCheck,
    ClipboardCheck,
    Hourglass,
    Link2,
    MessageCircle,
    PackageSearch,
    Pencil,
    Plus,
    Printer,
    Save,
    ShoppingCart,
    Trash2,
    Unlock,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState, type FocusEvent, type RefObject } from 'react';

/** Ao tocar num campo de valor, seleciona tudo: digitar substitui o valor em vez de emendar ("45,90" + "50" virava "45,9050").
 * O pequeno atraso evita o iPhone desfazer a seleção logo depois do toque. */
const selectOnFocus = (ev: FocusEvent<HTMLInputElement>) => {
    const el = ev.currentTarget;
    setTimeout(() => el.select(), 0);
};

type Hist = { id: number; number: string; status: OsStatus; date: string; km_in: number | null; summary: string | null };
interface Props {
    os: OsFull;
    history: Hist[];
    mechanics: { id: number; name: string }[];
    statuses: { value: OsStatus; label: string }[];
    serviceTypes: Record<string, string>;
}
type Tab = 'vistoria' | 'diag' | 'revisao' | 'itens' | 'fotos' | 'historico';

/** Mostra o motivo quando o servidor recusa mudar de etapa (ex.: falta vistoria). */
const showError = (errors: Record<string, string>) => {
    const msg = Object.values(errors)[0];
    if (msg) tell(msg);
};

/* ---------------------------------------------------- vistoria de entrada */
function Vistoria({ os, canEdit, onDone }: { os: OsFull; canEdit: boolean; onDone?: () => void }) {
    const [editing, setEditing] = useState(!os.inspected_at && canEdit);
    const { data, setData, patch, processing, errors } = useForm({
        km_in: os.km_in ? String(os.km_in) : '',
        fuel_level: os.fuel_level as number | null,
        checklist: (os.checklist ?? {}) as Record<string, boolean>,
        damages: (os.damages ?? []) as Damage[],
        // o mecânico confere o chassi no carro (para-brisa, assoalho ou cofre do motor)
        chassis: os.vehicle?.chassis ?? '',
    });
    const err = errors as Record<string, string>;

    if (!editing) {
        return (
            <div className="grid gap-3">
                {os.inspected_at ? (
                    <p className="flex flex-wrap items-center gap-2 text-[13px]">
                        <CircleCheck className="size-4 text-green-700" /> Vistoria feita em <b>{date(os.inspected_at, true)}</b>
                        {os.inspected_by && <span>por {os.inspected_by}</span>}
                        {canEdit && (
                            <button
                                type="button"
                                onClick={() => setEditing(true)}
                                className="ml-auto inline-flex items-center gap-1 text-[12px] font-semibold text-[#b51f1f] hover:underline"
                            >
                                <Pencil className="size-3.5" /> Alterar
                            </button>
                        )}
                    </p>
                ) : (
                    <p className="rounded-[3px] border border-amber-300 bg-amber-50 px-3 py-2 text-[13px]">
                        A vistoria é feita pelo mecânico quando o carro chega (km, combustível, itens e avarias).
                    </p>
                )}
                {os.inspected_at && (
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,560px)_260px]">
                        <div className="max-w-xl">
                            <CarDiagramEditorReadOnly damages={os.damages} />
                        </div>
                        <dl className="grid content-start gap-1 text-[13px]">
                            <div className="flex justify-between border-b border-[#eceef1] py-1">
                                <dt>Km</dt>
                                <dd className="font-bold tabular-nums">{km(os.km_in)}</dd>
                            </div>
                            <div className="flex justify-between border-b border-[#eceef1] py-1">
                                <dt>Chassi</dt>
                                <dd className="font-mono font-bold">{os.vehicle?.chassis || '—'}</dd>
                            </div>
                            <div className="flex justify-between border-b border-[#eceef1] py-1">
                                <dt>Combustível</dt>
                                <dd className="font-bold">{os.fuel_level !== null ? FUEL[os.fuel_level] : '—'}</dd>
                            </div>
                            {ENTRY_CHECKLIST.map((c) => (
                                <div key={c.key} className="flex justify-between border-b border-[#eceef1] py-1">
                                    <dt>{c.label}</dt>
                                    <dd className={os.checklist?.[c.key] ? 'font-bold text-green-700' : 'text-zinc-400'}>
                                        {os.checklist?.[c.key] ? 'SIM' : 'NÃO'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                )}
            </div>
        );
    }

    return (
        <form
            id="form-vistoria"
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                patch(route('os.vistoria', os.id), {
                    preserveScroll: true,
                    onSuccess: () => {
                        setEditing(false);
                        onDone?.();
                    },
                });
            }}
        >
            <p className="text-[13px] text-zinc-600">
                <b>Primeiro passo, antes do diagnóstico:</b> registre como o carro chegou. Isso protege a oficina se aparecer um risco depois.
            </p>
            <div className="grid gap-3 sm:grid-cols-[180px_1fr_220px]">
                <Field label="Km *" error={err.km_in}>
                    <Input
                        value={data.km_in}
                        onChange={(e) => setData('km_in', e.target.value.replace(/\D/g, ''))}
                        inputMode="numeric"
                        className="text-lg font-bold tabular-nums"
                    />
                </Field>
                <Field label="Combustível *" error={err.fuel_level} group>
                    <div className="grid grid-cols-5 overflow-hidden rounded-[3px] border border-[#b9bec6]">
                        {FUEL.map((f, i) => (
                            <button
                                key={f}
                                type="button"
                                onClick={() => setData('fuel_level', i)}
                                className={cn(
                                    'h-11 border-r border-[#d7dade] text-[13px] font-semibold last:border-r-0 md:h-8',
                                    data.fuel_level === i ? 'bg-zinc-900 text-white' : 'bg-card',
                                )}
                            >
                                {f}
                            </button>
                        ))}
                    </div>
                </Field>
                <Field label="Chassi" error={err.chassis}>
                    <Input
                        value={data.chassis}
                        onChange={(e) => setData('chassis', e.target.value.toUpperCase())}
                        maxLength={17}
                        className="font-mono uppercase"
                    />
                </Field>
            </div>
            <Field label="Itens no veículo" group>
                <div className="grid grid-cols-2 gap-x-3 gap-y-1 sm:grid-cols-5">
                    {ENTRY_CHECKLIST.map((c) => (
                        <label key={c.key} className="flex h-10 items-center gap-2 text-[14px] md:h-7 md:text-[13px]">
                            <input
                                type="checkbox"
                                className="size-5 accent-[#d42a2a] md:size-4"
                                checked={!!data.checklist[c.key]}
                                onChange={(e) => setData('checklist', { ...data.checklist, [c.key]: e.target.checked })}
                            />
                            {c.label}
                        </label>
                    ))}
                </div>
            </Field>
            <Field label="Avarias na lataria" group>
                <div className="max-w-3xl">
                    <CarDiagramEditor value={data.damages} onChange={(v) => setData('damages', v)} />
                </div>
            </Field>
            {/* foto da avaria é opcional e pode ser tirada aqui mesmo */}
            <div className="flex flex-wrap items-center gap-2 text-[12px] text-zinc-600">
                <PhotoUpload osId={os.id} className="w-full sm:w-auto" />
                <span>Foto das avarias (opcional){os.photos.length ? ` · ${os.photos.length} foto(s)` : ''}</span>
            </div>
            <div className="flex flex-wrap gap-2">
                <button
                    type="submit"
                    disabled={processing}
                    className={cn(
                        'h-12 items-center gap-2 rounded-[3px] bg-[#d42a2a] px-5 text-[15px] font-semibold text-white disabled:opacity-60 md:inline-flex md:h-9 md:text-[13px]',
                        os.inspected_at ? 'inline-flex' : 'hidden',
                    )}
                >
                    <ClipboardCheck className="size-5 md:size-4" /> {os.inspected_at ? 'Gravar alterações' : 'Concluir vistoria'}
                </button>
                {os.inspected_at && (
                    <button
                        type="button"
                        onClick={() => setEditing(false)}
                        className="inline-flex h-12 items-center gap-1 rounded-[3px] border border-[#c9cdd3] px-4 text-[13px] font-semibold md:h-9"
                    >
                        <X className="size-4" /> Cancelar
                    </button>
                )}
            </div>
        </form>
    );
}

function CarDiagramEditorReadOnly({ damages }: { damages: Damage[] }) {
    return (
        <div className="rounded-[4px] border border-[#d7dade] bg-white p-2 text-zinc-900">
            <CarDiagramSvg damages={damages} />
            <div className="mt-2">
                <DamageLegend damages={damages} />
            </div>
        </div>
    );
}

/* --------------------------------------- cadastro do cliente e do carro */
function CadastroForm({ os, checkin, onDone }: { os: OsFull; checkin: boolean; onDone: () => void }) {
    const c = os.client;
    const v = os.vehicle;
    const { data, setData, put, post, processing, errors } = useForm({
        client: {
            name: c?.name ?? '',
            phone: c?.phone ?? '',
            document: c?.document ?? '',
            email: c?.email ?? '',
            address: c?.address ?? '',
            city: c?.city ?? '',
        },
        vehicle: {
            plate: v?.plate ?? '',
            brand: v?.brand ?? '',
            model: v?.model ?? '',
            year: v?.year ?? '',
            color: v?.color ?? '',
            chassis: v?.chassis ?? '',
        },
    });
    const err = errors as Record<string, string>;
    const setC = (k: keyof typeof data.client, val: string) => setData('client', { ...data.client, [k]: val });
    const setV = (k: keyof typeof data.vehicle, val: string) => setData('vehicle', { ...data.vehicle, [k]: val });

    return (
        <form
            className="grid gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                const opts = { preserveScroll: true, onSuccess: onDone };
                if (checkin) post(route('os.checkin', os.id), opts);
                else put(route('os.cadastro', os.id), opts);
            }}
        >
            {checkin && (
                <p className="rounded-[3px] bg-cyan-50 px-3 py-2 text-[13px] text-cyan-900">
                    Confira os dados e complete o que faltar. Só a <b>placa</b> é obrigatória agora; o resto pode ficar para depois.
                </p>
            )}
            <p className="text-[11px] font-bold tracking-wide text-zinc-600 uppercase">Veículo</p>
            <div className="grid gap-3 sm:grid-cols-6">
                <Field label={checkin ? 'Placa *' : 'Placa'} className="sm:col-span-2" error={err['vehicle.plate']}>
                    <Input
                        value={data.vehicle.plate}
                        onChange={(e) => setV('plate', e.target.value.toUpperCase())}
                        maxLength={8}
                        className="font-mono text-lg font-bold tracking-widest uppercase"
                        autoFocus={checkin}
                    />
                </Field>
                <VehiclePicker
                    brand={data.vehicle.brand}
                    model={data.vehicle.model}
                    onBrand={(val) => setData('vehicle', { ...data.vehicle, brand: val })}
                    onModel={(val) => setData((d) => ({ ...d, vehicle: { ...d.vehicle, model: val } }))}
                    errors={{ model: err['vehicle.model'] }}
                    brandClassName="sm:col-span-2"
                    modelClassName="sm:col-span-2"
                />
                <Field label="Ano" className="sm:col-span-2">
                    <Input value={data.vehicle.year} onChange={(e) => setV('year', e.target.value)} inputMode="numeric" />
                </Field>
                <Field label="Cor" className="sm:col-span-2">
                    <Input value={data.vehicle.color} onChange={(e) => setV('color', e.target.value)} />
                </Field>
                <Field label="Chassi" className="sm:col-span-2" error={err['vehicle.chassis']}>
                    <Input
                        value={data.vehicle.chassis}
                        onChange={(e) => setV('chassis', e.target.value.toUpperCase())}
                        maxLength={17}
                        className="font-mono uppercase"
                    />
                </Field>
            </div>
            <p className="mt-1 text-[11px] font-bold tracking-wide text-zinc-600 uppercase">Cliente</p>
            <div className="grid gap-3 sm:grid-cols-6">
                <Field label="Nome" className="sm:col-span-4" error={err['client.name']}>
                    <Input value={data.client.name} onChange={(e) => setC('name', e.target.value)} />
                </Field>
                <Field label="WhatsApp" className="sm:col-span-2">
                    <Input value={data.client.phone} onChange={(e) => setC('phone', e.target.value)} inputMode="tel" />
                </Field>
                <Field label="CPF / CNPJ" className="sm:col-span-2">
                    <Input value={data.client.document} onChange={(e) => setC('document', e.target.value)} inputMode="numeric" />
                </Field>
                <Field label="E-mail" className="sm:col-span-4" error={err['client.email']}>
                    <Input type="email" value={data.client.email} onChange={(e) => setC('email', e.target.value)} />
                </Field>
                <Field label="Endereço" className="sm:col-span-4">
                    <Input value={data.client.address} onChange={(e) => setC('address', e.target.value)} />
                </Field>
                <Field label="Cidade" className="sm:col-span-2">
                    <Input value={data.client.city} onChange={(e) => setC('city', e.target.value)} />
                </Field>
            </div>
            <div className="flex justify-end">
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-11 items-center gap-1.5 rounded-[3px] border border-[#b51f1f] bg-[#d42a2a] px-4 text-[13px] font-semibold text-white disabled:opacity-60 md:h-9"
                >
                    <Save className="size-4" /> {checkin ? 'Confirmar chegada e liberar para o mecânico' : 'Gravar cadastro'}
                </button>
            </div>
        </form>
    );
}

/** Botão "próximo passo" no fim de cada etapa da sequência do mecânico. */
function NextStep({
    label,
    onClick,
    disabled,
    hint,
    className,
}: {
    label: string;
    onClick: () => void;
    disabled?: boolean;
    hint?: string;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-wrap items-center justify-end gap-3 border-t border-dashed border-[#c9cdd3] pt-3', className)}>
            {hint && <span className="text-[12px] text-zinc-600">{hint}</span>}
            <button
                type="button"
                onClick={onClick}
                disabled={disabled}
                className="inline-flex h-12 items-center gap-2 rounded-[3px] bg-[#d42a2a] px-5 text-[15px] font-semibold text-white disabled:opacity-60 md:h-9 md:text-[13px]"
            >
                <ArrowRight className="size-4" /> {label}
            </button>
        </div>
    );
}

/* --------------------------------------------------------------- etapas */
function Etapas({ status }: { status: OsStatus }) {
    const cur = FLOW.indexOf(status);
    const nextS = cur >= 0 ? FLOW[cur + 1] : undefined;
    return (
        <>
            {cur >= 0 && (
                <div className="grid gap-1.5 md:hidden">
                    <div className="flex justify-between gap-2 text-[12px] font-semibold text-zinc-600 dark:text-zinc-400">
                        <span>
                            Etapa {cur + 1} de {FLOW.length} · {STATUS[status].short}
                        </span>
                        {nextS && <span>Próxima: {STATUS[nextS].short}</span>}
                    </div>
                    <div className="flex gap-[3px]" aria-hidden="true">
                        {FLOW.map((s, i) => (
                            <span
                                key={s}
                                className={cn(
                                    'h-1.5 flex-1 rounded-full',
                                    i < cur ? 'bg-zinc-900 dark:bg-zinc-200' : i === cur ? 'bg-[#d42a2a]' : 'bg-zinc-300 dark:bg-zinc-700',
                                )}
                            />
                        ))}
                    </div>
                </div>
            )}
            <ol className="hidden overflow-x-auto rounded-lg border border-[#d7dade] bg-white text-[11px] font-semibold md:flex dark:bg-zinc-900">
                {FLOW.map((s, i) => (
                    <li
                        key={s}
                        className={cn(
                            'flex min-w-28 flex-1 items-center gap-1.5 border-r border-[#e3e5e8] px-2 py-1.5 whitespace-nowrap last:border-r-0',
                            i === cur ? 'bg-zinc-900 text-white' : i < cur ? 'text-zinc-700 dark:text-zinc-300' : 'text-zinc-400',
                        )}
                    >
                        <span
                            className={cn(
                                'grid size-4 place-items-center rounded-[2px] text-[10px]',
                                i === cur ? 'bg-[#d42a2a]' : i < cur ? STATUS[s].dot + ' text-white' : 'border border-zinc-300',
                            )}
                        >
                            {i < cur ? '✓' : i + 1}
                        </span>
                        {STATUS[s].short ?? STATUS[s].label}
                    </li>
                ))}
            </ol>
        </>
    );
}

/* ------------------------------------------------------------ revisão */
function Revisao({ os }: { os: OsFull }) {
    const [values, setValues] = useState<Record<string, RevisionValue>>({ ...(os.revision ?? {}) });
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const filled = Object.keys(values).length;

    const set = (k: string, v: RevisionValue) => {
        setValues((cur) => {
            const n = { ...cur };
            if (n[k] === v) delete n[k];
            else n[k] = v;
            return n;
        });
        setDirty(true);
    };
    // marca como OK o que ainda está em branco no grupo (o mecânico só toca no que tem problema)
    const restOk = (keys: string[]) => {
        setValues((cur) => {
            const n = { ...cur };
            keys.forEach((k) => (n[k] ??= 'ok'));
            return n;
        });
        setDirty(true);
    };
    // grava sozinho logo após cada toque (o mecânico não perde nada se mudar de etapa)
    useEffect(() => {
        if (!dirty) return;
        const t = setTimeout(() => {
            setSaving(true);
            router.patch(
                route('os.revision', os.id),
                { revision: values },
                { preserveScroll: true, preserveState: true, onSuccess: () => setDirty(false), onFinish: () => setSaving(false) },
            );
        }, 600);
        return () => clearTimeout(t);
    }, [values, dirty, os.id]);

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center gap-2 text-[13px]">
                <span>
                    Preenchidos: <b className="tabular-nums">{filled}</b> de {REVISION_TOTAL}
                </span>
                <span className="text-muted-foreground text-[12px]">
                    {saving || dirty ? 'Gravando…' : filled ? 'Gravado ✓' : 'Toque para marcar; grava sozinho'}
                </span>
                <span className="ml-auto flex gap-1.5">
                    {REVISION_VALUES.map((r) => (
                        <span key={r.value} className={cn('rounded-[2px] border px-1.5 py-0.5 text-[11px] font-bold', r.cls)}>
                            {r.label}: {Object.values(values).filter((v) => v === r.value).length}
                        </span>
                    ))}
                </span>
            </div>
            <details className="rounded-lg border border-[#e4e6ea] bg-[#f6f7f8] px-3 py-1.5 text-[13px] md:text-[12px] dark:bg-zinc-800">
                <summary className="cursor-pointer font-semibold">Como marcar (OK, Atenção, Trocar)</summary>
                <ul className="mt-1 grid gap-0.5">
                    {REVISION_VALUES.map((r) => (
                        <li key={r.value}>
                            <b>{r.label}:</b> {r.rule}.
                        </li>
                    ))}
                    <li>
                        <b>Em branco:</b> não verificado ou não existe neste carro.
                    </li>
                </ul>
            </details>
            <div className="grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
                {REVISION_GROUPS.map((g) => (
                    <div
                        key={g.title}
                        className="overflow-hidden rounded-xl border border-[#e4e6ea] md:rounded-lg md:border-[#d7dade] dark:border-zinc-800"
                    >
                        <div className="flex h-12 items-center border-b border-[#eceef1] bg-[#f7f8f9] px-3.5 md:h-8 md:px-2.5 dark:border-zinc-800 dark:bg-zinc-800">
                            <span className="flex-1 text-[15px] font-bold md:text-[11px] md:tracking-wide md:uppercase">{g.title}</span>
                            {g.items.some((it) => !values[it.key]) && (
                                <button
                                    type="button"
                                    onClick={() => restOk(g.items.map((it) => it.key))}
                                    className="h-9 rounded-lg border border-green-300 bg-green-50 px-3 text-[13px] font-bold text-green-800 md:h-6 md:rounded-md md:border-green-700 md:bg-white md:px-2.5 md:text-[11px] md:text-green-700 dark:bg-zinc-900"
                                >
                                    Resto OK
                                </button>
                            )}
                        </div>
                        {g.items.map((it) => (
                            <div
                                key={it.key}
                                className="flex items-center gap-1.5 border-b border-[#eceef1] py-2 pr-2.5 pl-3.5 last:border-b-0 md:gap-2 md:px-2.5 md:py-1.5 md:even:bg-[#f8f9fa] dark:border-zinc-800 dark:md:even:bg-zinc-900/60"
                            >
                                <span className="min-w-0 flex-1 text-[15px] leading-tight font-medium md:text-[13px] md:font-normal">{it.label}</span>
                                {REVISION_VALUES.map((r) => (
                                    <button
                                        key={r.value}
                                        type="button"
                                        onClick={() => set(it.key, r.value)}
                                        className={cn(
                                            'h-11 w-[52px] rounded-lg border text-[12px] font-extrabold md:h-7 md:w-11 md:rounded-md md:text-[11px]',
                                            values[it.key] === r.value
                                                ? r.cls
                                                : 'border-[#dfe2e6] bg-white text-zinc-500 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900',
                                        )}
                                        aria-pressed={values[it.key] === r.value}
                                    >
                                        {r.short}
                                    </button>
                                ))}
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        </div>
    );
}

/* ------------------------------------------------------ peças/serviços */
/** O que foi digitado no orçamento e ainda não foi gravado: o "Salvar orçamento" manda tudo de uma vez. */
type BudgetDraft = { items: Record<number, { quantity: number; unit_price: number }>; discount: number | null };
/** "1.234,56" ou "1234.56" -> 1234.56 */
const toNumber = (v: string) => Number(v.includes(',') ? v.replace(/\./g, '').replace(',', '.') : v) || 0;

/** Valor e quantidade de um item do orçamento (mesma lógica na tabela do computador e nos cartões do celular). */
function useItemEditor(item: OsItem, osId: number, draft: RefObject<BudgetDraft>) {
    // valores no formato brasileiro (45,90), como o balcão digita
    const [price, setPrice] = useState(item.unit_price ? item.unit_price.toFixed(2).replace('.', ',') : '');
    const [qty, setQty] = useState(String(item.quantity).replace('.', ','));
    const values = (p = price, q = qty) => ({ unit_price: toNumber(p), quantity: toNumber(q) || 1 });
    const keep = (p: string, q: string) => {
        draft.current.items[item.id] = values(p, q);
    };
    const save = () => {
        const v = values();
        if (v.unit_price === item.unit_price && v.quantity === item.quantity) return;
        router.put(route('os.items.update', [osId, item.id]), { ...item, ...v }, { preserveScroll: true });
    };
    const setApproval = (approval: 'aprovado' | 'recusado' | null) =>
        router.patch(route('os.items.approval', [osId, item.id]), { approval }, { preserveScroll: true });
    const remove = async () =>
        (await ask(`Remover "${item.description}"?`, { danger: true, okLabel: 'Remover' })) &&
        router.delete(route('os.items.destroy', [osId, item.id]), { preserveScroll: true });
    return {
        price,
        qty,
        changePrice: (p: string) => {
            setPrice(p);
            keep(p, qty);
        },
        changeQty: (q: string) => {
            setQty(q);
            keep(price, q);
        },
        save,
        setApproval,
        remove,
        noPrice: !item.unit_price && item.approval !== 'recusado',
    };
}

/** Item do orçamento no celular: cartão com campos grandes (a tabela cortava o valor para o lado). */
function ItemCard({ item, osId, draft }: { item: OsItem; osId: number; draft: RefObject<BudgetDraft> }) {
    const e = useItemEditor(item, osId, draft);
    const refused = item.approval === 'recusado';
    return (
        <div
            className={cn(
                'grid gap-2.5 border-b border-[#e3e5e8] px-3 py-3 last:border-b-0',
                e.noPrice && 'bg-amber-50/70 dark:bg-amber-950/20',
                refused && 'text-zinc-400',
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <span className="text-[11px] font-bold text-zinc-500 uppercase">{item.type === 'peca' ? 'Peça' : 'Serviço'}</span>
                    <p className={cn('text-[15px] leading-snug font-semibold', refused && 'line-through')}>
                        {item.description}
                        {item.extra && (
                            <span className="ml-1.5 rounded-[2px] bg-amber-400 px-1 align-middle text-[10px] font-bold text-black uppercase">
                                complementar
                            </span>
                        )}
                    </p>
                </div>
                <button
                    type="button"
                    aria-label="Remover item"
                    className="grid size-10 shrink-0 place-items-center rounded-[3px] text-zinc-500 hover:bg-red-50 hover:text-red-700"
                    onClick={e.remove}
                >
                    <Trash2 className="size-4" />
                </button>
            </div>
            <div className="grid grid-cols-[80px_minmax(0,1fr)] gap-2">
                <Field label="Qtd">
                    <Input
                        value={e.qty}
                        onChange={(ev) => e.changeQty(ev.target.value)}
                        onBlur={e.save}
                        inputMode="decimal"
                        onFocus={selectOnFocus}
                        className="h-11 text-right text-base tabular-nums"
                        aria-label="Quantidade"
                    />
                </Field>
                <Field label="Valor unitário (R$)">
                    <Input
                        value={e.price}
                        onChange={(ev) => e.changePrice(ev.target.value)}
                        onBlur={e.save}
                        inputMode="decimal"
                        onFocus={selectOnFocus}
                        className={cn('h-11 text-right text-base font-semibold tabular-nums', e.noPrice && 'border-amber-400')}
                        aria-label="Valor unitário"
                        placeholder="0,00"
                    />
                </Field>
            </div>
            <div className="flex items-center justify-between gap-2">
                <span className="flex items-center gap-1.5">
                    <button
                        type="button"
                        title="Cliente aprovou"
                        onClick={() => e.setApproval(item.approval === 'aprovado' ? null : 'aprovado')}
                        className={cn(
                            'grid size-10 place-items-center rounded-[3px] border',
                            item.approval === 'aprovado' ? 'border-green-700 bg-green-700 text-white' : 'border-[#c9cdd3] text-zinc-400',
                        )}
                    >
                        <Check className="size-4" />
                    </button>
                    <button
                        type="button"
                        title="Cliente recusou"
                        onClick={() => e.setApproval(refused ? null : 'recusado')}
                        className={cn(
                            'grid size-10 place-items-center rounded-[3px] border',
                            refused ? 'border-zinc-700 bg-zinc-700 text-white' : 'border-[#c9cdd3] text-zinc-400',
                        )}
                    >
                        <X className="size-4" />
                    </button>
                    <span className="text-[12px] text-zinc-500">{item.approval === 'aprovado' ? 'aprovado' : refused ? 'recusado' : 'pendente'}</span>
                </span>
                <span className="text-right">
                    <span className="block text-[10px] font-bold text-zinc-500 uppercase">Total</span>
                    <b className="text-[15px] tabular-nums">{money(item.total)}</b>
                </span>
            </div>
        </div>
    );
}

function ItemRow({ item, osId, draft }: { item: OsItem; osId: number; draft: RefObject<BudgetDraft> }) {
    const { price, qty, changePrice, changeQty, save, setApproval, remove, noPrice } = useItemEditor(item, osId, draft);
    return (
        <tr
            className={cn(
                'border-b border-[#e3e5e8] even:bg-[#f8f9fa] dark:even:bg-zinc-900/60',
                noPrice && 'bg-amber-50/70 even:bg-amber-50/70 dark:bg-amber-950/20',
                item.approval === 'recusado' && 'text-zinc-400',
            )}
        >
            <td className="px-2.5 py-1 text-[11px] font-bold uppercase">{item.type === 'peca' ? 'Peça' : 'Serviço'}</td>
            <td className="px-2.5 py-1">
                <span className={item.approval === 'recusado' ? 'line-through' : ''}>{item.description}</span>
                {item.extra && (
                    <span className="ml-1.5 rounded-[2px] bg-amber-400 px-1 text-[10px] font-bold text-black uppercase">complementar</span>
                )}
            </td>
            <td className="w-36 px-1.5 py-1">
                <span className="flex items-center gap-1">
                    <button
                        type="button"
                        title="Cliente aprovou"
                        onClick={() => setApproval(item.approval === 'aprovado' ? null : 'aprovado')}
                        className={cn(
                            'grid size-8 place-items-center rounded-[3px] border md:size-7',
                            item.approval === 'aprovado' ? 'border-green-700 bg-green-700 text-white' : 'border-[#c9cdd3] text-zinc-400',
                        )}
                    >
                        <Check className="size-4" />
                    </button>
                    <button
                        type="button"
                        title="Cliente recusou"
                        onClick={() => setApproval(item.approval === 'recusado' ? null : 'recusado')}
                        className={cn(
                            'grid size-8 place-items-center rounded-[3px] border md:size-7',
                            item.approval === 'recusado' ? 'border-zinc-700 bg-zinc-700 text-white' : 'border-[#c9cdd3] text-zinc-400',
                        )}
                    >
                        <X className="size-4" />
                    </button>
                    <span className="text-[11px] text-zinc-500">
                        {item.approval === 'aprovado' ? 'aprovado' : item.approval === 'recusado' ? 'recusado' : 'pendente'}
                    </span>
                </span>
            </td>
            <td className="w-20 px-1.5 py-1">
                <Input
                    value={qty}
                    onChange={(e) => changeQty(e.target.value)}
                    onBlur={save}
                    inputMode="decimal"
                    onFocus={selectOnFocus}
                    className="text-right tabular-nums"
                    aria-label="Quantidade"
                />
            </td>
            <td className="w-32 px-1.5 py-1">
                <Input
                    value={price}
                    onChange={(e) => changePrice(e.target.value)}
                    onBlur={save}
                    inputMode="decimal"
                    onFocus={selectOnFocus}
                    className={cn('text-right tabular-nums', noPrice && 'border-amber-400')}
                    aria-label="Valor unitário"
                    placeholder="0,00"
                />
            </td>
            <td className="w-28 px-2.5 py-1 text-right font-semibold tabular-nums">{money(item.total)}</td>
            <td className="w-10 px-1 py-1 text-center">
                <button
                    type="button"
                    aria-label="Remover item"
                    className="grid size-9 place-items-center rounded-[3px] text-zinc-500 hover:bg-red-50 hover:text-red-700 md:size-7"
                    onClick={remove}
                >
                    <Trash2 className="size-4" />
                </button>
            </td>
        </tr>
    );
}

function AddItem({ osId, sensitive }: { osId: number; sensitive: boolean }) {
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        type: 'peca' as 'servico' | 'peca',
        description: '',
        quantity: '1',
        unit_price: '',
    });
    return (
        <form
            className={cn(
                'grid grid-cols-2 items-end gap-2 border-t border-[#d7dade] bg-[#f6f7f8] p-2.5 dark:bg-zinc-800',
                sensitive ? 'sm:grid-cols-[130px_1fr_80px_120px_auto]' : 'sm:grid-cols-[130px_1fr_80px_auto]',
            )}
            onSubmit={(e) => {
                e.preventDefault();
                const n = (v: string) => (v.trim() === '' ? null : Number(v.replace(/\./g, '').replace(',', '.')) || 0);
                transform((d) => ({ ...d, quantity: n(d.quantity) ?? 1, unit_price: n(d.unit_price) }) as never);
                post(route('os.items.store', osId), { preserveScroll: true, onSuccess: () => reset('description', 'unit_price', 'quantity') });
            }}
        >
            <Field label="Tipo" className="col-span-2 sm:col-span-1">
                <select className={selectCls} value={data.type} onChange={(e) => setData('type', e.target.value as 'peca' | 'servico')}>
                    <option value="peca">Peça</option>
                    <option value="servico">Serviço</option>
                </select>
            </Field>
            <Field label="Descrição" error={errors.description} className="col-span-2 sm:col-span-1">
                <Input
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                    placeholder={data.type === 'peca' ? 'Peça' : 'Serviço'}
                />
            </Field>
            <Field label="Qtd">
                <Input
                    value={data.quantity}
                    onChange={(e) => setData('quantity', e.target.value)}
                    inputMode="decimal"
                    onFocus={selectOnFocus}
                    className="text-right tabular-nums"
                />
            </Field>
            {sensitive && (
                <Field label="Valor unitário">
                    <Input
                        value={data.unit_price}
                        onChange={(e) => setData('unit_price', e.target.value)}
                        inputMode="decimal"
                        onFocus={selectOnFocus}
                        className="text-right tabular-nums"
                    />
                </Field>
            )}
            <button
                type="submit"
                disabled={processing || !data.description}
                className="col-span-2 inline-flex h-11 items-center justify-center gap-1.5 rounded-[3px] border border-zinc-800 bg-zinc-900 px-3 text-[13px] font-semibold text-white disabled:opacity-50 sm:col-span-1 md:h-8"
            >
                <Plus className="size-4" /> Incluir
            </button>
        </form>
    );
}

function Totais({ os, draft, onSave, saving }: { os: OsFull; draft: RefObject<BudgetDraft>; onSave: () => void; saving: boolean }) {
    const { data, setData } = useForm({
        discount: String(os.discount ?? 0),
    });
    const num = toNumber;
    const total = Math.max(0, (os.subtotal ?? 0) - num(data.discount));
    return (
        <div className="grid gap-2.5">
            <div className="flex justify-between text-[13px]">
                <span>Subtotal</span>
                <b className="tabular-nums">{money(os.subtotal)}</b>
            </div>
            <Field label="Desconto">
                <Input
                    value={data.discount}
                    onChange={(e) => {
                        setData('discount', e.target.value);
                        draft.current.discount = num(e.target.value);
                    }}
                    inputMode="decimal"
                    onFocus={selectOnFocus}
                    className="text-right tabular-nums"
                />
            </Field>
            <div className="flex items-baseline justify-between rounded-[3px] bg-zinc-900 px-3 py-2 text-white">
                <span className="text-[12px] font-bold uppercase">Total</span>
                <b className="text-[20px] tabular-nums">{money(total)}</b>
            </div>
            {os.costs && os.costs.purchases > 0 && (
                <div className="grid gap-1 rounded-[3px] border border-dashed border-[#c9cdd3] px-2.5 py-2 text-[12px]">
                    <p className="text-[10px] font-bold tracking-wide text-zinc-500 uppercase">Só sócios</p>
                    {(() => {
                        // custo = compras de peças lançadas para esta OS
                        const cost = os.costs.purchases;
                        const margin = total - cost;
                        return (
                            <>
                                <p className="flex justify-between">
                                    <span>Peças compradas p/ esta OS</span>
                                    <b className="tabular-nums">{money(cost)}</b>
                                </p>
                                <p className="flex justify-between">
                                    <span>Margem bruta</span>
                                    <b className={cn('tabular-nums', margin < 0 ? 'text-[#b51f1f]' : 'text-green-800')}>
                                        {money(margin)} {total > 0 && `(${Math.round((margin / total) * 100)}%)`}
                                    </b>
                                </p>
                            </>
                        );
                    })()}
                </div>
            )}
            {os.items.length > 0 && (
                <button
                    type="button"
                    disabled={saving}
                    onClick={onSave}
                    className="inline-flex h-11 items-center justify-center gap-1.5 rounded-[3px] border border-zinc-800 bg-zinc-900 text-[14px] font-semibold text-white disabled:opacity-60 md:h-9 md:text-[13px]"
                >
                    <Save className="size-4" /> Salvar orçamento
                </button>
            )}
        </div>
    );
}

/* ------------------------------------------------------------ pagamentos */
function Pagamentos({ os, openSignal = 0 }: { os: OsFull; openSignal?: number }) {
    // etapa financeira: só depois que o cliente aprovou o orçamento (sinal, valor completo, Pix, cartão, link...)
    const canCharge = APPROVED_STATUSES.includes(os.status);
    // em "Aguardando pagamento", lançar o sinal ou o pagamento libera o carro para o mecânico
    const releases = os.status === 'pagamento';
    const [open, setOpen] = useState(openSignal > 0);
    // abre pelo botão "Lançar pagamento"; depois de registrar, a tela zera o sinal e o formulário fecha
    useEffect(() => setOpen(openSignal > 0), [openSignal]);
    const total = os.total ?? 0;
    const billed = os.billed_total ?? 0;
    const remaining = Math.max(0, Math.round((total - billed) * 100) / 100);
    const { data, setData, post, processing, errors, reset } = useForm({
        amount: remaining ? remaining.toFixed(2).replace('.', ',') : '',
        payment_method: os.payment_link ? 'link' : 'pix',
        installments: '1',
        received: true as boolean,
    });
    const multi = ['credito', 'parcelado', 'boleto'].includes(data.payment_method);
    const err = errors as Record<string, string>;

    return (
        <div className="grid gap-2.5">
            {(os.payments ?? []).length > 0 && (
                <table className="w-full text-[12px]">
                    <tbody>
                        {os.payments!.map((p) => (
                            <tr key={p.id} className="border-b border-[#e3e5e8]">
                                <td className="py-1">
                                    {PAYMENT[p.payment_method ?? ''] ?? '—'}
                                    {p.installments ? ` ${p.installment}/${p.installments}` : ''}
                                    <span className={cn('block text-[11px]', p.paid_at ? 'text-green-700' : 'text-amber-700')}>
                                        {p.paid_at
                                            ? `Recebido ${p.paid_at.split('-').reverse().join('/')}`
                                            : `Vence ${p.due_date.split('-').reverse().join('/')}`}
                                    </span>
                                </td>
                                <td className="py-1 text-right font-semibold tabular-nums">{money(p.amount)}</td>
                                <td className="w-8 py-1 text-right">
                                    <button
                                        type="button"
                                        title="Excluir pagamento"
                                        className="text-zinc-400 hover:text-red-700"
                                        onClick={async () =>
                                            (await ask('Excluir este pagamento?', { danger: true, okLabel: 'Excluir' })) &&
                                            router.delete(route('os.payments.destroy', [os.id, p.id]), { preserveScroll: true })
                                        }
                                    >
                                        <Trash2 className="size-3.5" />
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
            <div className="grid grid-cols-2 gap-1 text-[12px]">
                <span>Recebido</span>
                <b className="text-right text-green-800 tabular-nums">{money(os.paid_total)}</b>
                <span>A receber (parcelas)</span>
                <b className="text-right tabular-nums">{money(billed - (os.paid_total ?? 0))}</b>
                <span>Falta lançar</span>
                <b className={cn('text-right tabular-nums', remaining > 0 && 'text-[#b51f1f]')}>{money(remaining)}</b>
            </div>
            {!canCharge && (
                <p className="border-t border-dashed border-[#c9cdd3] pt-2 text-[11px] text-zinc-500">
                    O pagamento é lançado depois que o cliente aprovar o orçamento.
                </p>
            )}
            {canCharge && total > 0 && remaining > 0 && <PayLink os={os} remaining={remaining} />}
            {canCharge && total > 0 && remaining > 0 && !open && (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="justify-self-start border-t border-dashed border-[#c9cdd3] pt-2 text-[12px] font-semibold text-zinc-600 underline-offset-2 hover:text-zinc-900 hover:underline dark:text-zinc-400"
                >
                    + Lançar pagamento
                </button>
            )}
            {canCharge && total > 0 && remaining > 0 && open && (
                <form
                    className="grid gap-2 border-t border-dashed border-[#c9cdd3] pt-2.5"
                    onSubmit={async (e) => {
                        e.preventDefault();
                        const n = Number(data.installments) > 1 ? ` em ${data.installments}x` : '';
                        const ok = await ask(
                            `Registrar pagamento de ${money(toNumber(data.amount))} (${PAYMENT[data.payment_method] ?? data.payment_method}${n})${data.received ? ', recebido agora' : ''}?` +
                                (releases ? '\nO carro será liberado para o mecânico começar.' : ''),
                            { okLabel: 'Registrar' },
                        );
                        if (ok) post(route('os.payments.store', os.id), { preserveScroll: true, onSuccess: () => reset() });
                    }}
                >
                    <div className="grid grid-cols-2 gap-2">
                        <Field label="Valor" error={err.amount}>
                            <Input
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                inputMode="decimal"
                                onFocus={selectOnFocus}
                                className="text-right tabular-nums"
                            />
                        </Field>
                        <Field label="Forma">
                            <select className={selectCls} value={data.payment_method} onChange={(e) => setData('payment_method', e.target.value)}>
                                {Object.entries(PAYMENT).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    {multi && (
                        <Field label="Parcelas">
                            <select className={selectCls} value={data.installments} onChange={(e) => setData('installments', e.target.value)}>
                                {Array.from({ length: 12 }, (_, i) => i + 1).map((i) => (
                                    <option key={i} value={i}>
                                        {i}x {i > 1 ? `de ${money((Number(data.amount.replace(/\./g, '').replace(',', '.')) || 0) / i)}` : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <label className="flex items-center gap-2 text-[12px] font-medium">
                        <input
                            type="checkbox"
                            className="size-4 accent-[#d42a2a]"
                            checked={data.received}
                            onChange={(e) => setData('received', e.target.checked)}
                        />
                        {Number(data.installments) > 1 ? '1ª parcela recebida agora' : 'Recebido agora'}
                    </label>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="inline-flex h-11 flex-1 items-center justify-center rounded-[3px] border border-[#c9cdd3] text-[13px] font-semibold md:h-8"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex h-11 flex-1 items-center justify-center gap-1.5 rounded-[3px] border border-green-800 bg-green-700 text-[13px] font-semibold text-white disabled:opacity-60 md:h-8"
                        >
                            <CircleCheck className="size-4" /> Registrar
                        </button>
                    </div>
                </form>
            )}
        </div>
    );
}

/** Link de pagamento gerado na InfinitePay: o balcão cola aqui e manda pelo WhatsApp. */
function PayLink({ os, remaining }: { os: OsFull; remaining: number }) {
    const [link, setLink] = useState(os.payment_link ?? '');
    const [amount, setAmount] = useState(remaining.toFixed(2).replace('.', ','));
    const url = link.trim();
    const valid = /^https:\/\/\S+$/.test(url);
    const value = toNumber(amount);
    const first = os.client?.name?.split(' ')[0] ?? '';
    const start = os.status === 'pagamento';
    const text = [
        `Olá, ${first}! Aqui é da Pista 1 Mecânica Automotiva.`,
        start
            ? `Seu orçamento da OS ${os.number} foi aprovado. Para começarmos o serviço, segue o link de pagamento${value ? ` (${money(value)})` : ''}:`
            : `Segue o link para pagamento da OS ${os.number}${value ? ` (${money(value)})` : ''}:`,
        url,
        '',
        start ? 'Pode pagar no Pix ou no cartão. Assim que o pagamento for confirmado, o mecânico já começa.' : 'Pode pagar no Pix ou no cartão.',
    ].join('\n');
    const wa = valid ? whatsapp(os.client?.phone, text) : null;
    const save = () => router.post(route('os.payment_link', os.id), { link: url, amount }, { preserveScroll: true, onError: showError });

    return (
        <div className="grid gap-2 border-t border-dashed border-[#c9cdd3] pt-2.5">
            <p className="text-[12px] font-semibold">Link de pagamento (InfinitePay)</p>
            <p className="text-[11px] text-zinc-500">
                Gere o link na InfinitePay com o valor do sinal ou do total, cole aqui e envie. Quando o pagamento cair, lance em “+ Lançar pagamento”
                com a forma “Link de pagamento”.
            </p>
            <div className="grid grid-cols-[1fr_7rem] gap-2">
                <Field label="Link">
                    <Input value={link} onChange={(e) => setLink(e.target.value)} placeholder="https://..." inputMode="url" />
                </Field>
                <Field label="Valor do link">
                    <Input
                        value={amount}
                        onChange={(e) => setAmount(e.target.value)}
                        inputMode="decimal"
                        onFocus={selectOnFocus}
                        className="text-right tabular-nums"
                    />
                </Field>
            </div>
            {link && !valid && <p className="text-[11px] text-amber-700">Cole o link completo (começa com https://).</p>}
            {wa ? (
                <a
                    href={wa}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={save}
                    className="inline-flex h-11 items-center justify-center gap-1.5 rounded-[3px] border border-green-800 bg-green-700 text-[13px] font-semibold text-white md:h-8"
                >
                    <MessageCircle className="size-4" /> Enviar link pelo WhatsApp
                </a>
            ) : (
                <button
                    type="button"
                    disabled={!valid}
                    onClick={save}
                    className="inline-flex h-11 items-center justify-center gap-1.5 rounded-[3px] border border-[#c9cdd3] text-[13px] font-semibold disabled:opacity-50 md:h-8"
                >
                    {valid ? 'Guardar link (cliente sem telefone)' : 'Enviar link pelo WhatsApp'}
                </button>
            )}
            {valid && <p className="text-[11px] text-zinc-500">O link também aparece no orçamento do cliente, no botão “Pagar agora”.</p>}
        </div>
    );
}

/* ----------------------------------------------------------------- tela */
export default function OsShow({ os, history, mechanics, statuses, serviceTypes }: Props) {
    const { auth } = usePage<SharedData>().props;
    const sensitive = auth.can.sensitive;
    const isMechanic = auth.user.role === 'mecanico';
    const [busy, setBusy] = useState(false);
    const [cadastro, setCadastro] = useState<'checkin' | 'edit' | null>(null);
    // "Enviar orçamento ao cliente": WhatsApp ou impresso (cliente esperando na sala)
    const [sending, setSending] = useState(false);
    // remarcar o agendamento ('agenda') ou marcar a volta do carro para o serviço ('volta'): escolhe um horário livre na agenda
    const [rescheduling, setRescheduling] = useState<false | 'agenda' | 'volta'>(false);
    const [newSlot, setNewSlot] = useState<AgendaChoice | null>(null);
    const [slotError, setSlotError] = useState<string | undefined>();
    const draft = useRef<BudgetDraft>({ items: {}, discount: null });
    // "Lançar pagamento" do aviso de orçamento aprovado abre o formulário na aba Peças e serviços
    const [payOpen, setPayOpen] = useState(0);
    useEffect(() => setPayOpen(0), [os.billed_total]);
    const needsInspection = ['recebido', 'diagnostico'].includes(os.status) && !os.inspected_at;
    // o tipo de serviço define a ficha de trabalho: revisão/preventiva = checklist; defeito/outro = diagnóstico
    const work = workFor(os.service_type);
    // sequência enquanto o carro está com o mecânico (vale para todos os perfis):
    // 1 vistoria → 2 diagnóstico/checklist → 3 peças → 4 fotos (opcional)
    const sequence = ['recebido', 'diagnostico'].includes(os.status);
    const workTab: Tab = work.checklist ? 'revisao' : 'diag';
    const lockWork = sequence && !os.inspected_at;
    const lockAfter = sequence && !os.work_done_at;
    const n = (i: number, label: string) => (sequence ? `${i} · ${label}` : label);
    const defaultTab = (): Tab => {
        if (sequence) return !os.inspected_at ? 'vistoria' : !os.work_done_at ? workTab : 'itens';
        if (needsInspection && !sensitive) return 'vistoria';
        if (sensitive && ['orcamento', 'aprovacao', 'pagamento', 'pecas', 'execucao'].includes(os.status)) return 'itens';
        return workTab;
    };
    const [tab, setTab] = useState<Tab>(defaultTab);
    // a etapa mudou (Cliente chegou, Iniciar atendimento, vistoria ou diagnóstico concluídos...): abre a aba da etapa nova.
    // Antes a tela ficava parada numa aba bloqueada e era preciso sair e entrar de novo.
    const stage = `${os.status}|${!!os.inspected_at}|${!!os.work_done_at}`;
    const lastStage = useRef(stage);
    useEffect(() => {
        if (lastStage.current === stage) return;
        lastStage.current = stage;
        setTab(defaultTab());
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [stage]);
    // quem está esperando outra pessoa (mecânico esperando o balcão, balcão esperando o mecânico ou o cliente)
    // vê a tela se atualizar sozinha, sem precisar sair e entrar de novo
    const waiting = isMechanic ? !!WAITING_FOR[os.status] : ['recebido', 'diagnostico', 'aprovacao', 'execucao'].includes(os.status);
    const poll = usePoll(20000, { only: ['os'] }, { autoStart: false });
    useEffect(() => {
        if (waiting) poll.start();
        else poll.stop();
        return () => poll.stop();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [waiting]);
    // se o balcão trocar o tipo, a aba que sumiu dá lugar à que ficou
    useEffect(() => {
        if (tab === 'diag' && !work.diag) setTab('revisao');
        if (tab === 'revisao' && !work.checklist) setTab('diag');
    }, [work.diag, work.checklist, tab]);
    const diag = useForm({ diagnosis: os.diagnosis ?? '', complaint: os.complaint ?? '' });
    const goTab = (t: Tab) => {
        setTab(t);
        requestAnimationFrame(() => document.getElementById('os-abas')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    };
    // etapa 2 concluída: libera peças e fotos
    const concludeWork = () => {
        setBusy(true);
        router.patch(
            route('os.work_done', os.id),
            { diagnosis: diag.data.diagnosis },
            {
                preserveScroll: true,
                onSuccess: () => goTab('itens'),
                onError: showError,
                onFinish: () => setBusy(false),
            },
        );
    };
    const workLabel = work.checklist && !work.diag ? 'Concluir checklist' : 'Concluir diagnóstico';

    const next = nextStep(os.status, auth.user.role);
    const v = os.vehicle;
    const active = os.items.filter((i) => i.approval !== 'recusado');
    const pendingPrice = active.some((i) => !i.unit_price);
    const pendingExtras = os.items.filter((i) => i.extra && i.approval === null);
    const extrasPriced = pendingExtras.length > 0 && pendingExtras.every((i) => (i.unit_price ?? 0) > 0);
    // a vistoria começa depois de "Iniciar atendimento" (em "Recebido" o carro ainda espera o mecânico)
    const canInspect = !['aguardando', 'recebido', 'entregue', 'cancelada'].includes(os.status);
    // "Trocar = entra no orçamento": o que foi marcado assim no checklist e ainda não virou item
    const revision = (os.revision ?? {}) as Record<string, string>;
    const trocar = work.checklist
        ? REVISION_GROUPS.flatMap((g) => g.items)
              .filter((i) => revision[i.key] === 'trocar')
              .filter((i) => !os.items.some((it) => it.description.toLowerCase().includes(i.label.toLowerCase())))
        : [];
    const canSuggest = trocar.length > 0 && ['recebido', 'diagnostico', 'orcamento'].includes(os.status);
    // um de cada vez (o sistema não aceita dois envios ao mesmo tempo)
    const addTrocar = (labels: string[]) => {
        const [first, ...rest] = labels;
        if (!first) return;
        setBusy(true);
        router.post(
            route('os.items.store', os.id),
            { type: 'peca', description: first, quantity: 1 },
            { preserveScroll: true, onSuccess: () => addTrocar(rest), onFinish: () => !rest.length && setBusy(false) },
        );
    };

    const openBalance = Math.max(0, Math.round(((os.total ?? 0) - (os.billed_total ?? 0)) * 100) / 100);
    const setStatus = async (status: OsStatus) => {
        // o carro não sai sem o balcão ver quanto falta receber
        if (status === 'entregue' && sensitive && openBalance > 0.009) {
            const ok = await ask(
                `Ainda falta receber ${money(openBalance)} desta OS. Entregar o carro mesmo assim? O valor fica em "A receber" no financeiro.`,
                { okLabel: 'Entregar mesmo assim', danger: true },
            );
            if (!ok) return;
        }
        setBusy(true);
        router.patch(route('os.status', os.id), { status }, { preserveScroll: true, onError: showError, onFinish: () => setBusy(false) });
    };

    // grava tudo o que foi digitado no orçamento (valores, quantidades e desconto) e anota no histórico
    const saveBudget = () => {
        setBusy(true);
        const d = draft.current;
        router.post(
            route('os.budget.save', os.id),
            { items: Object.entries(d.items).map(([id, v]) => ({ id: Number(id), ...v })), discount: d.discount },
            {
                preserveScroll: true,
                onSuccess: () => {
                    draft.current = { items: {}, discount: null };
                },
                onError: showError,
                onFinish: () => setBusy(false),
            },
        );
    };

    // orçamento entregue ao cliente: a OS passa para "Aguardando aprovação"
    const sendByPrint = () => {
        setBusy(true);
        router.patch(
            route('os.status', os.id),
            { status: 'aprovacao' },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSending(false);
                    window.location.href = route('os.print', [os.id, 'cliente']);
                },
                onError: showError,
                onFinish: () => setBusy(false),
            },
        );
    };

    /** Ação principal da etapa (botão vermelho). Algumas abrem um passo antes de mudar. */
    const primary = (() => {
        if (os.status === 'aguardando' && sensitive) return { label: 'Cliente chegou', run: () => setCadastro('checkin') };
        if (os.status === 'diagnostico' && !os.inspected_at)
            // já na aba da vistoria: o botão grava a vistoria preenchida (antes mandava "fazer" o que já estava na tela)
            return tab === 'vistoria'
                ? {
                      label: 'Concluir vistoria',
                      run: () => (document.getElementById('form-vistoria') as HTMLFormElement | null)?.requestSubmit(),
                  }
                : {
                      label: 'Fazer vistoria de entrada',
                      run: () => {
                          setTab('vistoria');
                          requestAnimationFrame(() => document.getElementById('os-abas')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                      },
                  };
        // diagnóstico/checklist ainda aberto: concluir antes de enviar
        if (os.status === 'diagnostico' && !os.work_done_at) {
            // já na aba do diagnóstico/checklist: o botão conclui e segue (no celular é o único botão, no rodapé)
            const onWorkTab = tab === 'revisao' || tab === 'diag';
            return onWorkTab ? { label: `${workLabel} e seguir para peças`, run: concludeWork } : { label: workLabel, run: () => goTab(workTab) };
        }
        if (os.status === 'orcamento' && sensitive && (active.length === 0 || pendingPrice))
            return {
                label: 'Lançar valores',
                run: () => {
                    goTab('itens');
                    // cursor no primeiro valor em branco
                    setTimeout(() => {
                        const inputs = [...document.querySelectorAll<HTMLInputElement>('#os-abas input[aria-label="Valor unitário"]')].filter(
                            (i) => i.offsetParent !== null,
                        );
                        (inputs.find((i) => i.classList.contains('border-amber-400')) ?? inputs[0])?.focus();
                    }, 350);
                },
            };
        if (os.status === 'orcamento' && sensitive) return { label: 'Enviar orçamento ao cliente', run: () => setSending(true) };
        // aprovado: o mecânico só começa depois do sinal ou do pagamento
        if (os.status === 'pagamento' && sensitive)
            return {
                label: 'Lançar pagamento',
                run: () => {
                    goTab('itens');
                    setPayOpen((n) => n + 1);
                },
            };
        if (!next) return null;
        return { label: next.label, run: () => setStatus(next.to) };
    })();

    const saveDiag = () => {
        if (sensitive) diag.patch(route('os.update', os.id), { preserveScroll: true });
        else diag.patch(route('os.diagnosis', os.id), { preserveScroll: true });
    };

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'F8') {
                e.preventDefault();
                window.location.href = route('os.print', [os.id, sensitive ? 'cliente' : work.print]);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [os.id, sensitive, work.print]);

    // mensagens de WhatsApp prontas para cada etapa
    const first = os.client?.name?.split(' ')[0];
    const car = `${v?.title ?? 'carro'}${v?.plate ? ` (${plate(v.plate)})` : ''}`;
    const budgetText = [
        `Olá, ${first}! Aqui é da Pista 1 Mecânica Automotiva.`,
        `Orçamento da OS ${os.number} — ${car}:`,
        '',
        ...active.map((i) => `• ${i.description}${i.quantity !== 1 ? ` (${i.quantity}x)` : ''} — ${money(i.total)}`),
        '',
        `*Total: ${money(os.total)}*`,
        '',
        os.public_url
            ? `Veja os detalhes, as fotos e aprove item por item por aqui:\n${os.public_url}`
            : 'Podemos seguir com o serviço? Responda SIM para autorizar.',
    ].join('\n');
    const extraText = [
        `Olá, ${first}! Durante o serviço no seu ${car} encontramos mais um item:`,
        '',
        ...pendingExtras.map((i) => `• ${i.description} — ${money(i.total)}`),
        '',
        `O que você já aprovou continua sendo feito. Aprove ou recuse este item aqui:\n${os.public_url}`,
    ].join('\n');
    const readyText = `Olá, ${first}! Seu ${car} está pronto para retirada na Pista 1. Total: ${money(os.total)}.`;
    const arrivedText = `Olá, ${first}! Recebemos seu ${car} na Pista 1. Assim que o diagnóstico ficar pronto, mandamos o orçamento por aqui.`;
    const scheduledText = `Olá, ${first}! Aqui é da Pista 1. Confirmando seu agendamento${os.scheduled_at ? ` para ${date(os.scheduled_at, true)}` : ''}. Qualquer coisa, é só chamar.`;
    const waFor: Partial<Record<OsStatus, [string, string]>> = {
        aguardando: ['Confirmar agendamento', scheduledText],
        recebido: ['Avisar que recebemos', arrivedText],
        aprovacao: ['Reenviar orçamento', budgetText],
        pronto: ['Avisar que está pronto', readyText],
    };
    const waStep = sensitive ? waFor[os.status] : undefined;
    const wa = waStep ? whatsapp(os.client?.phone, waStep[1]) : null;
    const budgetWa = sensitive && os.status === 'orcamento' ? whatsapp(os.client?.phone, budgetText) : null;
    const waExtra = sensitive && extrasPriced && os.public_url ? whatsapp(os.client?.phone, extraText) : null;

    // imprime só a ficha do tipo de serviço desta OS (sem tipo definido, as duas)
    const printTypes: [string, string][] = [
        ...(sensitive ? ([['cliente', 'Via do cliente (orçamento / OS)']] as [string, string][]) : []),
        ['entrada', 'Vistoria de entrada'],
        ...(work.diag ? ([['diagnostico', 'Ficha de diagnóstico']] as [string, string][]) : []),
        ...(work.checklist ? ([['revisao', work.checklistTitle]] as [string, string][]) : []),
    ];

    const histCols: Col<Hist>[] = [
        { label: 'Data', render: (r) => date(r.date), className: 'w-24' },
        { label: 'OS', render: (r) => r.number, className: 'w-20' },
        { label: 'Km', render: (r) => km(r.km_in), align: 'right', className: 'w-28' },
        { label: 'Serviços', render: (r) => <span className="line-clamp-1">{r.summary}</span> },
        { label: 'Situação', render: (r) => <Situacao status={r.status} />, hide: 'md' },
    ];
    const evCols: Col<OsEvent>[] = [
        { label: 'Data / hora', render: (r) => date(r.created_at, true), className: 'w-36' },
        { label: 'Situação', render: (r) => (r.status ? <Situacao status={r.status} /> : '—'), className: 'w-48' },
        { label: 'Ocorrência', render: (r) => r.note ?? '' },
        { label: 'Usuário', render: (r) => r.user ?? '', hide: 'md' },
    ];

    return (
        <AppLayout
            title={`OS ${os.number} · ${v?.plate ? plate(v.plate) : 'sem placa'} · ${v?.title ?? ''}`}
            code="ATD030"
            toolbar={
                <>
                    {primary && (
                        <Tool
                            primary
                            icon={<ArrowRight />}
                            label={primary.label}
                            onClick={primary.run}
                            disabled={busy}
                            className="hidden md:inline-flex"
                        />
                    )}
                    {auth.can.master && os.status === 'pagamento' && (
                        <Tool
                            icon={<Unlock />}
                            label="Liberar sem pagamento"
                            disabled={busy}
                            onClick={async () =>
                                (await ask('Liberar o carro para o mecânico sem o sinal ou o pagamento? Fica anotado no histórico.', {
                                    okLabel: 'Liberar',
                                })) && setStatus('execucao')
                            }
                        />
                    )}
                    {sensitive && os.status === 'execucao' && (
                        <Tool icon={<PackageSearch />} label="Aguardando peças" onClick={() => setStatus('pecas')} disabled={busy} />
                    )}
                    {sensitive && os.status === 'aguardando' && (
                        <Tool
                            icon={<CalendarClock />}
                            label="Remarcar"
                            onClick={() => {
                                setNewSlot(null);
                                setSlotError(undefined);
                                setRescheduling('agenda');
                            }}
                        />
                    )}
                    {/* o cliente aprovou e levou o carro: marca o dia em que ele volta e deixa o carro (vaga de serviço) */}
                    {sensitive && RETURN_STATUSES.includes(os.status) && (
                        <Tool
                            icon={<CalendarClock />}
                            label={os.return_at ? 'Remarcar a volta' : 'Agendar a volta'}
                            onClick={() => {
                                setNewSlot(null);
                                setSlotError(undefined);
                                setRescheduling('volta');
                            }}
                        />
                    )}
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <button className="inline-flex h-11 items-center gap-1.5 rounded-xl border border-[#dfe2e6] bg-white px-3.5 text-[14px] font-semibold md:h-8 md:rounded-md md:border-[#c9cdd3] md:px-2.5 md:text-[13px] dark:border-zinc-700 dark:bg-zinc-900">
                                <Printer className="size-4" /> Imprimir{' '}
                                <kbd className="hidden rounded-[2px] border px-1 font-mono text-[10px] font-normal text-zinc-500 md:inline">F8</kbd>
                                <ChevronDown className="size-3.5" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-72 rounded-[4px] p-1">
                            {printTypes.map(([k, label]) => (
                                <DropdownMenuItem key={k} asChild className="h-9 rounded-[3px] text-[13px]">
                                    <a href={route('os.print', [os.id, k])}>{label}</a>
                                </DropdownMenuItem>
                            ))}
                            {isMechanic && (
                                <p className="px-2 py-1.5 text-[11px] text-zinc-500">
                                    Preencheu no papel? Tire uma foto da ficha e anexe na aba Fotos.
                                </p>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                    {wa && waStep && <Tool icon={<MessageCircle className="text-green-600" />} label={waStep[0]} href={wa} external />}
                    {waExtra && <Tool icon={<MessageCircle className="text-amber-600" />} label="Enviar item complementar" href={waExtra} external />}
                    {sensitive && !['entregue', 'cancelada', 'aguardando'].includes(os.status) && (
                        <Tool icon={<ShoppingCart />} label="Comprar peças" href={route('compras.index', { os: os.id })} />
                    )}
                    {sensitive && os.public_url && ['orcamento', 'aprovacao', 'pagamento', 'pecas', 'execucao'].includes(os.status) && (
                        <Tool
                            icon={<Link2 />}
                            label="Copiar link"
                            onClick={() => {
                                navigator.clipboard?.writeText(os.public_url!);
                                tell('Link do orçamento copiado. Cole na conversa com o cliente.', 'Link copiado');
                            }}
                        />
                    )}
                    {sensitive && (
                        <select
                            aria-label="Alterar etapa"
                            className={cn(selectCls, 'w-auto md:w-40')}
                            value=""
                            onChange={(e) => e.target.value && setStatus(e.target.value as OsStatus)}
                        >
                            <option value="">Alterar etapa…</option>
                            {statuses
                                .filter((s) => s.value !== os.status)
                                .map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                        </select>
                    )}
                    {auth.can.master && (
                        <Tool
                            danger
                            icon={<Trash2 />}
                            label="Excluir"
                            onClick={async () =>
                                (await ask(
                                    `Excluir a OS ${os.number}? Não pode ser desfeito.` +
                                        (os.payments?.length ? '\nOs pagamentos já lançados continuam no financeiro, sem a OS.' : ''),
                                    { title: 'Excluir ordem de serviço', danger: true, okLabel: 'Excluir OS' },
                                )) && router.delete(route('os.destroy', os.id))
                            }
                        />
                    )}
                </>
            }
        >
            <Head title={`OS ${os.number} · ${v?.plate ? plate(v.plate) : 'sem placa'}`} />
            <div className="grid gap-2 md:gap-3">
                <Etapas status={os.status} />

                <p className="-mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 px-0.5 text-[12px] text-zinc-600">
                    <span>
                        Nesta etapa <Since iso={os.status_since} status={os.status} className="text-[12px]" />
                    </span>
                    <span>· Origem: {ORIGIN[os.origin] ?? os.origin}</span>
                    {os.service_type && <span>· {SERVICE_TYPE[os.service_type]}</span>}
                </p>

                {/* avisos: o que fazer agora nesta etapa */}
                {isMechanic && WAITING_FOR[os.status] && (
                    <p className="flex items-center gap-2 rounded-[3px] border border-amber-300 bg-amber-50 px-3 py-2 text-[14px] font-medium dark:border-amber-800 dark:bg-amber-950/40">
                        <Hourglass className="size-4" /> {WAITING_FOR[os.status]}
                    </p>
                )}
                {sensitive && os.status === 'aguardando' && os.confirmed === false && (
                    <div className="flex flex-wrap items-center gap-2 rounded-[3px] border border-amber-300 bg-amber-50 px-3 py-2 text-[13px] dark:border-amber-800 dark:bg-amber-950/40">
                        <span>
                            <b>Agendado pelo site, a confirmar.</b> O cliente recebeu um botão para confirmar pelo WhatsApp. Quando a mensagem dele
                            chegar, toque em <b>Confirmado</b>. Sem confirmação, pode ser trote.
                        </span>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => router.patch(route('os.confirm', os.id), {}, { preserveScroll: true, onError: showError })}
                            className="inline-flex h-10 items-center gap-1.5 rounded-[3px] border border-amber-700 bg-white px-3 text-[13px] font-semibold text-amber-900 disabled:opacity-50 md:h-7 dark:bg-zinc-900"
                        >
                            <Check className="size-4" /> Confirmado
                        </button>
                    </div>
                )}
                {sensitive && os.status === 'aguardando' && (
                    <p className="flex flex-wrap items-center gap-2 rounded-[3px] border border-zinc-300 bg-white px-3 py-2 text-[13px] dark:bg-zinc-900">
                        <span>
                            Quando o cliente chegar, clique em <b>Cliente chegou</b>: confira a placa e complete o cadastro. O carro entra na fila do
                            mecânico.
                        </span>
                    </p>
                )}
                {needsInspection && os.status === 'diagnostico' && (
                    <p className="flex items-center gap-2 rounded-[3px] border border-red-300 bg-red-50 px-3 py-2 text-[13px] font-medium dark:border-red-800 dark:bg-red-950/40">
                        <ClipboardCheck className="size-4 shrink-0 text-red-700" />
                        <span>
                            Faça a <b>vistoria de entrada</b> antes do diagnóstico (km, combustível, itens e avarias).
                        </span>
                    </p>
                )}
                {os.approved_at && APPROVED_STATUSES.includes(os.status) && (
                    <div className="flex flex-wrap items-center gap-2 rounded-[3px] border border-green-300 bg-green-50 px-3 py-2 text-[13px] dark:border-green-800 dark:bg-green-950/40">
                        <CircleCheck className="size-4 text-green-700" />
                        <span>
                            <b>Orçamento aprovado</b> em {date(os.approved_at, true)}
                            {os.approval_name && <> pelo link ({os.approval_name})</>}
                            {os.approval_note && <> · “{os.approval_note}”</>}
                            {os.status === 'pagamento' && (
                                <>
                                    . <b>Aguardando pagamento:</b> o mecânico só começa depois do sinal ou do pagamento.
                                </>
                            )}
                            {['pecas', 'execucao'].includes(os.status) && <>. O carro voltou para o mecânico.</>}
                        </span>
                        {sensitive && (os.billed_total ?? 0) < (os.total ?? 0) && (
                            <span className="flex flex-wrap items-center gap-2">
                                <span>
                                    Próximo passo: <b>pagamento</b> (sinal ou valor completo: Pix, cartão, transferência…).
                                </span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        goTab('itens');
                                        setPayOpen((n) => n + 1);
                                    }}
                                    className="hidden h-9 items-center gap-1.5 rounded-[3px] border border-green-800 bg-white px-3 text-[13px] font-semibold text-green-800 md:inline-flex md:h-7 dark:bg-zinc-900"
                                >
                                    Lançar pagamento
                                </button>
                            </span>
                        )}
                    </div>
                )}
                {pendingExtras.length > 0 && (
                    <p className="flex flex-wrap items-center gap-2 rounded-[3px] border border-amber-300 bg-amber-50 px-3 py-2 text-[13px] dark:border-amber-800 dark:bg-amber-950/40">
                        <b>{pendingExtras.length} item(ns) complementar(es) aguardando o cliente.</b>
                        {sensitive
                            ? extrasPriced
                                ? 'Clique em "Enviar item complementar" para o cliente aprovar pelo link.'
                                : 'Lance o valor na aba Peças e serviços e envie para o cliente.'
                            : 'Não execute esses itens até o cliente aprovar.'}
                    </p>
                )}
                {os.rejected_at && os.status === 'orcamento' && (
                    <p className="flex flex-wrap items-center gap-2 rounded-[3px] border border-red-300 bg-red-50 px-3 py-2 text-[13px] dark:border-red-800 dark:bg-red-950/40">
                        <b className="text-red-800">Cliente NÃO aprovou nenhum item</b> em {date(os.rejected_at, true)} ({os.approval_name})
                        {os.approval_note && <span>· “{os.approval_note}”</span>}
                        {sensitive && (
                            <span>Ajuste e reenvie, ou entregue o carro (se cobrar diagnóstico, inclua o item "Taxa de diagnóstico").</span>
                        )}
                    </p>
                )}
                {sensitive && os.status === 'orcamento' && !os.rejected_at && (
                    <p className="flex items-center gap-2 rounded-[3px] border border-violet-300 bg-violet-50 px-3 py-2 text-[13px] dark:border-violet-800 dark:bg-violet-950/40">
                        <span>
                            O mecânico enviou o diagnóstico. Lance os valores em <b>Peças e serviços</b> e clique em{' '}
                            <b>Enviar orçamento ao cliente</b>: pelo WhatsApp ou impresso, se o cliente estiver esperando.
                        </span>
                    </p>
                )}

                <Block
                    title="Dados da ordem de serviço"
                    actions={
                        sensitive && (
                            <button
                                type="button"
                                onClick={() => setCadastro('edit')}
                                className="inline-flex items-center gap-1 text-[12px] font-semibold text-[#b51f1f] hover:underline"
                            >
                                <Pencil className="size-3.5" /> Completar / corrigir cadastro
                            </button>
                        )
                    }
                >
                    <div className="grid grid-cols-2 gap-x-3 gap-y-2.5 md:grid-cols-4 xl:grid-cols-6">
                        <Field label="Nº OS">
                            <ReadOnly className="font-bold">
                                {os.number} <OriginTag origin={os.origin} />
                            </ReadOnly>
                        </Field>
                        <Field label="Etapa">
                            <ReadOnly>
                                <Situacao status={os.status} />
                            </ReadOnly>
                        </Field>
                        <Field label="Agendado para">
                            <ReadOnly>
                                {os.scheduled_at ? `${date(os.scheduled_at, true)} · ${BOOKING_KIND[os.booking_kind ?? 'orcamento']}` : '—'}
                            </ReadOnly>
                        </Field>
                        {os.return_at && (
                            <Field label="Volta do carro">
                                <ReadOnly className="font-semibold">{date(os.return_at, true)} · Serviço</ReadOnly>
                            </Field>
                        )}
                        <Field label="Chegou em">
                            <ReadOnly>{os.checked_in_at ? date(os.checked_in_at, true) : '—'}</ReadOnly>
                        </Field>
                        <Field label="Placa">
                            <ReadOnly>{v?.plate ? <Placa value={v.plate} /> : <span className="text-amber-700">informar na chegada</span>}</ReadOnly>
                        </Field>
                        <Field label="Km entrada">
                            <ReadOnly className="font-semibold tabular-nums">{km(os.km_in)}</ReadOnly>
                        </Field>
                        <Field label="Veículo" className="col-span-2">
                            <ReadOnly>
                                {v?.title || '—'}
                                {v?.color ? ` · ${v.color}` : ''}
                            </ReadOnly>
                        </Field>
                        <Field label="Cliente" className="col-span-2">
                            <ReadOnly>
                                {sensitive && os.client ? (
                                    <a href={route('clientes.show', os.client.id)} className="text-[#b51f1f] hover:underline">
                                        {os.client.name}
                                    </a>
                                ) : (
                                    os.client?.name
                                )}
                            </ReadOnly>
                        </Field>
                        {sensitive && (
                            <>
                                <Field label="WhatsApp">
                                    <ReadOnly>{phone(os.client?.phone)}</ReadOnly>
                                </Field>
                                <Field label="CPF / CNPJ">
                                    <ReadOnly>{documentFmt(os.client?.document) || <span className="text-zinc-400">completar</span>}</ReadOnly>
                                </Field>
                            </>
                        )}
                        <Field label="Mecânico" className="col-span-2">
                            {sensitive ? (
                                <select
                                    className={selectCls}
                                    value={os.mechanic?.id ?? ''}
                                    onChange={(e) =>
                                        router.patch(route('os.update', os.id), { mechanic_id: e.target.value || null }, { preserveScroll: true })
                                    }
                                >
                                    <option value="">— quem estiver livre —</option>
                                    {mechanics.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <ReadOnly>{os.mechanic?.name}</ReadOnly>
                            )}
                        </Field>
                        <Field label="Tipo de serviço">
                            {sensitive ? (
                                <select
                                    className={selectCls}
                                    value={os.service_type ?? ''}
                                    onChange={(e) =>
                                        router.patch(route('os.update', os.id), { service_type: e.target.value || null }, { preserveScroll: true })
                                    }
                                >
                                    <option value="">—</option>
                                    {Object.entries(serviceTypes).map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <ReadOnly>{os.service_type ? SERVICE_TYPE[os.service_type] : '—'}</ReadOnly>
                            )}
                        </Field>
                    </div>
                </Block>

                <div
                    id="os-abas"
                    className="bg-card scroll-mt-16 overflow-hidden rounded-xl border border-[#e4e6ea] md:rounded-lg md:border-[#d7dade] dark:border-zinc-800"
                >
                    <div className="px-1 md:bg-[#f7f8f9] md:px-2 dark:md:bg-zinc-800/60">
                        <Tabs<Tab>
                            value={tab}
                            onChange={setTab}
                            tabs={[
                                {
                                    value: 'vistoria',
                                    label: n(1, 'Vistoria de entrada'),
                                    badge: os.inspected_at ? (
                                        <CircleCheck className="size-3.5 text-green-700" />
                                    ) : canInspect ? (
                                        <span className="rounded-[2px] bg-[#d42a2a] px-1 text-[10px] text-white">fazer</span>
                                    ) : null,
                                },
                                ...(work.diag ? [{ value: 'diag' as Tab, label: n(2, 'Relato e diagnóstico'), locked: lockWork }] : []),
                                ...(work.checklist
                                    ? [
                                          {
                                              value: 'revisao' as Tab,
                                              label: n(2, work.checklistTitle),
                                              locked: lockWork,
                                              badge: Object.keys(os.revision ?? {}).length ? (
                                                  <span className="rounded-[2px] bg-zinc-200 px-1 text-[10px] dark:bg-zinc-700">
                                                      {Object.keys(os.revision).length}
                                                  </span>
                                              ) : null,
                                          },
                                      ]
                                    : []),
                                {
                                    value: 'itens',
                                    label: n(3, 'Peças e serviços'),
                                    locked: lockAfter,
                                    badge: os.items.length ? (
                                        <span
                                            className={cn(
                                                'rounded-[2px] px-1 text-[10px]',
                                                sensitive && pendingPrice ? 'bg-amber-400 text-black' : 'bg-zinc-200 dark:bg-zinc-700',
                                            )}
                                        >
                                            {os.items.length}
                                        </span>
                                    ) : null,
                                },
                                {
                                    value: 'fotos',
                                    label: n(4, 'Fotos'),
                                    locked: lockAfter,
                                    badge: os.photos.length ? (
                                        <span className="rounded-[2px] bg-zinc-200 px-1 text-[10px] dark:bg-zinc-700">{os.photos.length}</span>
                                    ) : null,
                                },
                                { value: 'historico', label: 'Histórico' },
                            ]}
                        />
                    </div>

                    <div className="p-3">
                        {tab === 'diag' && (
                            <div className="grid gap-3 lg:grid-cols-2">
                                <Field label="O que o cliente relatou">
                                    {sensitive ? (
                                        <textarea
                                            rows={8}
                                            className={textareaCls}
                                            value={diag.data.complaint}
                                            onChange={(e) => diag.setData('complaint', e.target.value)}
                                        />
                                    ) : (
                                        <div className="min-h-40 rounded-[3px] border border-[#d7dade] bg-[#f7f8f9] px-3 py-2 text-[16px] leading-relaxed whitespace-pre-line md:text-[14px] dark:bg-zinc-800">
                                            {os.complaint || '—'}
                                        </div>
                                    )}
                                </Field>
                                <Field label="Diagnóstico do mecânico">
                                    <textarea
                                        rows={8}
                                        className={textareaCls}
                                        placeholder="O que foi encontrado, testes feitos, o que precisa trocar…"
                                        value={diag.data.diagnosis}
                                        onChange={(e) => diag.setData('diagnosis', e.target.value)}
                                    />
                                </Field>
                                {diag.isDirty && os.work_done_at && (
                                    <div className="lg:col-span-2">
                                        <Tool primary icon={<Save />} label="Gravar" onClick={saveDiag} disabled={diag.processing} />
                                    </div>
                                )}
                                {!os.work_done_at && canInspect && (
                                    <NextStep
                                        onClick={concludeWork}
                                        disabled={busy}
                                        label={`${workLabel} e seguir para peças`}
                                        className="hidden md:flex lg:col-span-2"
                                    />
                                )}
                            </div>
                        )}

                        {tab === 'revisao' && (
                            <div className="grid gap-3">
                                {!work.diag && (
                                    <div className="rounded-[3px] border-l-4 border-[#d42a2a] bg-[#f6f7f8] px-3 py-2 text-[15px] whitespace-pre-line md:text-[13px] dark:bg-zinc-800">
                                        <span className="block text-[11px] font-semibold text-zinc-600 uppercase">O que o cliente pediu</span>
                                        {os.complaint || '—'}
                                    </div>
                                )}
                                <Revisao os={os} />
                                {!work.diag && (
                                    <Field label="Observações do mecânico">
                                        <textarea
                                            rows={4}
                                            className={textareaCls}
                                            value={diag.data.diagnosis}
                                            onChange={(e) => diag.setData('diagnosis', e.target.value)}
                                        />
                                        {diag.isDirty && os.work_done_at && (
                                            <div className="mt-2">
                                                <Tool
                                                    primary
                                                    icon={<Save />}
                                                    label="Gravar observações"
                                                    onClick={saveDiag}
                                                    disabled={diag.processing}
                                                />
                                            </div>
                                        )}
                                    </Field>
                                )}
                                {!os.work_done_at && canInspect && (
                                    <NextStep
                                        onClick={concludeWork}
                                        disabled={busy}
                                        label={`${workLabel} e seguir para peças`}
                                        className="hidden md:flex"
                                    />
                                )}
                            </div>
                        )}

                        {tab === 'itens' && canSuggest && (
                            <div className="mb-3 rounded-[3px] border border-amber-300 bg-amber-50 px-3 py-2.5 text-[14px] md:text-[13px] dark:border-amber-800 dark:bg-amber-950/40">
                                <p className="font-semibold">Marcados como “Trocar” no checklist e ainda fora do orçamento:</p>
                                <ul className="mt-1.5 grid gap-1.5">
                                    {trocar.map((i) => (
                                        <li key={i.key} className="flex items-center justify-between gap-2">
                                            <span>{i.label}</span>
                                            <button
                                                type="button"
                                                disabled={busy}
                                                onClick={() => addTrocar([i.label])}
                                                className="inline-flex h-10 items-center gap-1 rounded-[3px] border border-zinc-800 bg-white px-3 text-[13px] font-semibold disabled:opacity-50 md:h-7 dark:bg-zinc-900"
                                            >
                                                <Plus className="size-3.5" /> Incluir
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                                {trocar.length > 1 && (
                                    <button
                                        type="button"
                                        disabled={busy}
                                        onClick={() => addTrocar(trocar.map((i) => i.label))}
                                        className="mt-2 inline-flex h-10 items-center gap-1 rounded-[3px] border border-zinc-800 bg-zinc-900 px-3 text-[13px] font-semibold text-white disabled:opacity-50 md:h-8"
                                    >
                                        <Plus className="size-3.5" /> Incluir todos
                                    </button>
                                )}
                            </div>
                        )}

                        {tab === 'itens' && (
                            <div className={cn('grid gap-3', sensitive && 'xl:grid-cols-[1fr_260px]')}>
                                <div className="min-w-0 overflow-hidden rounded-[4px] border border-[#c9cdd3]">
                                    {sensitive ? (
                                        <>
                                            <div className="md:hidden">
                                                {os.items.map((i) => (
                                                    <ItemCard key={`${i.id}-${i.unit_price}-${i.quantity}`} item={i} osId={os.id} draft={draft} />
                                                ))}
                                                {!os.items.length && (
                                                    <p className="text-muted-foreground px-3 py-6 text-center text-[14px]">
                                                        Nenhuma peça ou serviço lançado.
                                                    </p>
                                                )}
                                            </div>
                                            <div className="hidden overflow-x-auto md:block">
                                                <table className="w-full min-w-[700px] text-[13px]">
                                                    <thead>
                                                        <tr className="border-b border-[#c9cdd3] bg-[#eceef1] text-left text-[11px] font-bold text-zinc-600 uppercase dark:bg-zinc-800">
                                                            <th className="h-8 w-20 px-2.5">Tipo</th>
                                                            <th className="px-2.5">Descrição</th>
                                                            <th className="px-2.5">Cliente</th>
                                                            <th className="px-2.5 text-right">Qtd</th>
                                                            <th className="px-2.5 text-right">Vl. unit.</th>
                                                            <th className="px-2.5 text-right">Total</th>
                                                            <th />
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {os.items.map((i) => (
                                                            <ItemRow
                                                                key={`${i.id}-${i.unit_price}-${i.quantity}`}
                                                                item={i}
                                                                osId={os.id}
                                                                draft={draft}
                                                            />
                                                        ))}
                                                        {!os.items.length && (
                                                            <tr>
                                                                <td colSpan={7} className="text-muted-foreground px-3 py-6 text-center">
                                                                    Nenhuma peça ou serviço lançado.
                                                                </td>
                                                            </tr>
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </>
                                    ) : (
                                        <Grid
                                            cols={[
                                                {
                                                    label: 'Tipo',
                                                    render: (r: OsItem) => (
                                                        <span className="text-[11px] font-bold uppercase">
                                                            {r.type === 'peca' ? 'Peça' : 'Serviço'}
                                                        </span>
                                                    ),
                                                    className: 'w-20',
                                                },
                                                {
                                                    label: 'Descrição',
                                                    render: (r: OsItem) => (
                                                        <span className={r.approval === 'recusado' ? 'text-zinc-400 line-through' : ''}>
                                                            {r.description}
                                                            {r.extra && (
                                                                <span className="ml-1.5 rounded-[2px] bg-amber-400 px-1 text-[10px] font-bold text-black uppercase">
                                                                    complementar
                                                                </span>
                                                            )}
                                                        </span>
                                                    ),
                                                },
                                                {
                                                    label: 'Cliente',
                                                    render: (r: OsItem) =>
                                                        r.approval === 'aprovado' ? (
                                                            <b className="text-green-700">✓ pode fazer</b>
                                                        ) : r.approval === 'recusado' ? (
                                                            <span className="text-zinc-500">não fazer</span>
                                                        ) : (
                                                            <span className="text-amber-700">aguardando</span>
                                                        ),
                                                    className: 'w-28',
                                                },
                                                { label: 'Qtd', render: (r: OsItem) => r.quantity, align: 'right', className: 'w-16' },
                                                ...(isMechanic && ['recebido', 'diagnostico'].includes(os.status)
                                                    ? [
                                                          {
                                                              label: '',
                                                              render: (r: OsItem) => (
                                                                  <button
                                                                      type="button"
                                                                      aria-label="Tirar este pedido"
                                                                      className="grid size-9 place-items-center rounded-[3px] text-zinc-500 hover:bg-red-50 hover:text-red-700 md:size-7"
                                                                      onClick={async (ev) => {
                                                                          ev.stopPropagation();
                                                                          if (
                                                                              await ask(`Tirar "${r.description}" do pedido?`, {
                                                                                  danger: true,
                                                                                  okLabel: 'Tirar',
                                                                              })
                                                                          )
                                                                              router.delete(route('os.items.destroy', [os.id, r.id]), {
                                                                                  preserveScroll: true,
                                                                              });
                                                                      }}
                                                                  >
                                                                      <Trash2 className="size-4" />
                                                                  </button>
                                                              ),
                                                              className: 'w-12',
                                                              align: 'center' as const,
                                                          },
                                                      ]
                                                    : []),
                                            ]}
                                            rows={os.items}
                                            rowKey={(r) => r.id}
                                            empty="Nenhuma peça ou serviço lançado."
                                        />
                                    )}
                                    {sensitive && pendingPrice && (
                                        <p className="border-t border-amber-300 bg-amber-50 px-3 py-1.5 text-[12px] dark:bg-amber-950/30">
                                            Itens em amarelo estão sem valor.
                                        </p>
                                    )}
                                    <AddItem osId={os.id} sensitive={sensitive} />
                                </div>
                                {sensitive && (
                                    <div className="grid content-start gap-3">
                                        <Block title="Totais">
                                            <Totais
                                                key={`${os.total}-${os.down_payment}-${os.discount}`}
                                                os={os}
                                                draft={draft}
                                                onSave={saveBudget}
                                                saving={busy}
                                            />
                                        </Block>
                                        <Block title="Pagamentos">
                                            <Pagamentos key={`${os.total}-${os.billed_total}`} os={os} openSignal={payOpen} />
                                        </Block>
                                    </div>
                                )}
                                {sequence && os.work_done_at && (
                                    <NextStep
                                        onClick={() => goTab('fotos')}
                                        label="Seguir para fotos"
                                        hint="Fotos são opcionais. Se não precisar, toque em Enviar para o balcão."
                                    />
                                )}
                            </div>
                        )}

                        {tab === 'fotos' && (
                            <div className="grid gap-3">
                                <div className="flex flex-wrap items-center gap-3">
                                    <PhotoUpload osId={os.id} className="w-full sm:w-auto" />
                                    <p className="text-muted-foreground text-[12px]">
                                        Opcional.
                                        {sensitive && ' As fotos marcadas para o cliente aparecem no link do orçamento.'}
                                        {sequence && ' Quando terminar, toque em Enviar para o balcão.'}
                                    </p>
                                </div>
                                <PhotoGallery photos={os.photos} osId={os.id} canManage={sensitive} canDeleteAll={sensitive} />
                            </div>
                        )}

                        {tab === 'vistoria' &&
                            (os.status === 'recebido' ? (
                                <div className="grid justify-items-start gap-3 rounded-[3px] border border-cyan-300 bg-cyan-50 px-4 py-4 text-[15px] md:text-[13px] dark:border-cyan-800 dark:bg-cyan-950/40">
                                    {auth.user.role === 'balcao' ? (
                                        <p>
                                            <b>Na fila do mecânico.</b> Ele toca em <b>Iniciar atendimento</b> e faz a vistoria de entrada. Esta tela
                                            se atualiza sozinha.
                                        </p>
                                    ) : (
                                        <p>
                                            <b>Carro na oficina, esperando o mecânico.</b> Toque em <b>Iniciar atendimento</b> para começar: a
                                            vistoria de entrada vem logo em seguida.
                                        </p>
                                    )}
                                    <button
                                        type="button"
                                        hidden={auth.user.role === 'balcao'}
                                        onClick={() => setStatus('diagnostico')}
                                        disabled={busy}
                                        className="hidden h-9 items-center gap-1.5 rounded-[3px] border border-[#c42525] bg-[#d42a2a] px-4 text-[13px] font-semibold text-white disabled:opacity-60 md:inline-flex"
                                    >
                                        <ArrowRight className="size-4" /> Iniciar atendimento
                                    </button>
                                </div>
                            ) : (
                                <Vistoria os={os} canEdit={canInspect} onDone={() => sequence && !os.work_done_at && goTab(workTab)} />
                            ))}

                        {tab === 'historico' && (
                            <div className="grid gap-3">
                                <Block title="Passagens anteriores deste veículo" bodyClassName="p-0">
                                    <Grid
                                        cols={histCols}
                                        rows={history}
                                        rowKey={(r) => r.id}
                                        onRowClick={(r) => router.visit(route('os.show', r.id))}
                                        empty="Primeira vez deste carro na oficina."
                                    />
                                </Block>
                                <Block title="Movimentação desta OS" bodyClassName="p-0">
                                    <Grid cols={evCols} rows={os.events} rowKey={(r) => r.id} />
                                </Block>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {primary && (
                <>
                    {/* espaço para a lista não ficar escondida atrás do botão fixo */}
                    <div className="h-20 md:hidden" aria-hidden="true" />
                    <div className="no-print fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 border-t border-[#e4e6ea] bg-white/95 px-4 py-2.5 shadow-[0_-4px_16px_rgba(15,16,18,0.06)] backdrop-blur md:hidden dark:border-zinc-800 dark:bg-zinc-950/95">
                        <button
                            disabled={busy}
                            onClick={primary.run}
                            className="flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-[#d42a2a] text-[16px] font-bold text-white shadow-sm disabled:opacity-60"
                        >
                            <ArrowRight className="size-5" /> {primary.label}
                        </button>
                    </div>
                </>
            )}

            <Dialog open={!!rescheduling} onOpenChange={(o) => !busy && !o && setRescheduling(false)}>
                <DialogContent className="max-h-[90svh] overflow-y-auto rounded-[4px] sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{rescheduling === 'volta' ? 'Agendar a volta do carro' : 'Remarcar agendamento'}</DialogTitle>
                    </DialogHeader>
                    {rescheduling === 'volta' && (
                        <AgendaPicker
                            initialDate={os.return_at ? os.return_at.slice(0, 10) : ''}
                            fixedKind="servico"
                            ignoreOs={os.id}
                            error={slotError}
                            onChange={(v) => {
                                setNewSlot(v);
                                setSlotError(undefined);
                            }}
                        />
                    )}
                    {rescheduling === 'agenda' && (
                        <AgendaPicker
                            initialDate={os.scheduled_at ? os.scheduled_at.slice(0, 10) : ''}
                            initialKind={os.booking_kind ?? 'orcamento'}
                            ignoreOs={os.id}
                            error={slotError}
                            onChange={(v) => {
                                setNewSlot(v);
                                setSlotError(undefined);
                            }}
                        />
                    )}
                    <div className="flex flex-wrap justify-end gap-2">
                        {rescheduling === 'volta' && os.return_at && (
                            <button
                                type="button"
                                disabled={busy}
                                onClick={async () => {
                                    const ok = await ask(`Desmarcar a volta do carro de ${date(os.return_at, true)}?`, {
                                        okLabel: 'Desmarcar',
                                        danger: true,
                                    });
                                    if (!ok) return;
                                    setBusy(true);
                                    router.delete(route('os.return.cancel', os.id), {
                                        preserveScroll: true,
                                        onSuccess: () => setRescheduling(false),
                                        onFinish: () => setBusy(false),
                                    });
                                }}
                                className="mr-auto h-10 rounded-[3px] px-2 text-[13px] font-semibold text-[#b51f1f] hover:underline disabled:opacity-50 md:h-8"
                            >
                                Desmarcar a volta
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setRescheduling(false)}
                            className="h-10 rounded-[3px] border border-[#c9cdd3] px-4 text-[13px] font-semibold md:h-8"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            disabled={!newSlot || busy}
                            onClick={() => {
                                if (!newSlot) return;
                                setBusy(true);
                                const opts = {
                                    preserveScroll: true,
                                    onSuccess: () => setRescheduling(false),
                                    onError: (e: Record<string, string>) => setSlotError(Object.values(e)[0]),
                                    onFinish: () => setBusy(false),
                                };
                                if (rescheduling === 'volta') {
                                    router.put(route('os.return', os.id), { scheduled_at: newSlot.scheduled_at, encaixe: newSlot.encaixe }, opts);
                                } else {
                                    router.patch(route('os.reschedule', os.id), newSlot, opts);
                                }
                            }}
                            className="h-10 rounded-[3px] border border-[#c42525] bg-[#d42a2a] px-4 text-[13px] font-semibold text-white disabled:opacity-50 md:h-8"
                        >
                            {rescheduling === 'volta' ? 'Marcar a volta' : 'Remarcar'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>

            <Dialog open={sending} onOpenChange={(o) => !busy && setSending(o)}>
                <DialogContent className="rounded-[4px] sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Enviar orçamento ao cliente</DialogTitle>
                    </DialogHeader>
                    <p className="text-[14px] text-zinc-700 dark:text-zinc-300">
                        OS {os.number} · {car} · total <b>{money(os.total)}</b>. Como o cliente vai receber?
                    </p>
                    <div className="grid gap-2.5">
                        {budgetWa ? (
                            <a
                                href={budgetWa}
                                target="_blank"
                                rel="noopener noreferrer"
                                onClick={() => {
                                    setSending(false);
                                    setStatus('aprovacao');
                                }}
                                className="flex h-14 items-center justify-center gap-2 rounded-[4px] bg-[#1f9d55] text-[16px] font-bold text-white md:h-12 md:text-[15px]"
                            >
                                <MessageCircle className="size-5" /> Enviar pelo WhatsApp
                            </a>
                        ) : (
                            <p className="rounded-[3px] border border-amber-300 bg-amber-50 px-3 py-2 text-[13px] dark:border-amber-800 dark:bg-amber-950/40">
                                Cliente sem telefone no cadastro: para mandar pelo WhatsApp, complete o cadastro.
                            </p>
                        )}
                        <button
                            type="button"
                            disabled={busy}
                            onClick={sendByPrint}
                            className="flex h-14 items-center justify-center gap-2 rounded-[4px] border border-[#c9cdd3] bg-white text-[16px] font-bold text-zinc-900 disabled:opacity-60 md:h-12 md:text-[15px] dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                        >
                            <Printer className="size-5" /> Imprimir (cliente na sala de espera)
                        </button>
                    </div>
                    <p className="text-[12px] text-zinc-500">
                        A OS passa para <b>Aguardando aprovação</b>. Pelo WhatsApp, o cliente aprova item por item no link. Se ele aprovar na hora,
                        clique em <b>Cliente aprovou tudo</b>.
                    </p>
                </DialogContent>
            </Dialog>

            <Dialog open={cadastro !== null} onOpenChange={(o) => !o && setCadastro(null)}>
                <DialogContent className="max-h-[92vh] overflow-y-auto rounded-[4px] sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{cadastro === 'checkin' ? 'Cliente chegou: confira os dados' : 'Cadastro do cliente e do veículo'}</DialogTitle>
                    </DialogHeader>
                    {cadastro && <CadastroForm os={os} checkin={cadastro === 'checkin'} onDone={() => setCadastro(null)} />}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
