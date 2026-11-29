import { DAMAGE } from '@/lib/os';
import { cn } from '@/lib/utils';
import type { Damage, DamageType } from '@/types';
import { Undo2 } from 'lucide-react';
import { useRef, useState } from 'react';

/*
 * Diagrama de avarias da lataria.
 * v3 (atual): desenho técnico só em linhas (public/images/vistoria-carro.webp): os dois lados em cima;
 *   traseira, vista de cima e frente embaixo.
 * v2: carro em 5 vistas desenhado aqui, como nas fichas de vistoria de papel:
 *   lado direito (passageiro) em cima, frente | vista de cima | traseira no meio, lado esquerdo (motorista) embaixo.
 * v1 (antigo): só a vista de cima. As OS que já têm marcas no desenho antigo continuam nele,
 * para as marcas não mudarem de lugar (a posição é guardada em % do desenho).
 */

const INK = '#1f2328';
const GLASS = '#dfe6ee';
const TIRE = '#2a2d31';
const RIM = '#9aa1a9';
const HEAD = '#fde68a';
const TAIL = '#ef4444';

/* ---------------------------------------------------------------- v2 */
const W2 = 1000;
const H2 = 664;

/** Lateral do carro, frente para a esquerda (560 x 172). */
function SideView() {
    const wheel = (cx: number) => (
        <g>
            <circle cx={cx} cy={134} r={35} fill={TIRE} />
            <circle cx={cx} cy={134} r={21} fill={RIM} stroke={INK} strokeWidth={1.5} />
            <circle cx={cx} cy={134} r={6} fill={INK} />
            {[0, 72, 144, 216, 288].map((a) => (
                <line
                    key={a}
                    x1={cx}
                    y1={134}
                    x2={cx + 19 * Math.cos((a * Math.PI) / 180)}
                    y2={134 + 19 * Math.sin((a * Math.PI) / 180)}
                    stroke={INK}
                    strokeWidth={2}
                />
            ))}
        </g>
    );
    return (
        <g stroke={INK} strokeLinejoin="round" strokeLinecap="round">
            {/* carroceria */}
            <path
                d="M 14 128 C 4 126 2 112 4 100 C 6 90 12 84 26 80 L 168 66 L 240 24 C 262 14 360 12 392 16 C 420 22 452 46 474 62 L 532 66 C 548 68 556 76 556 88 L 558 118 C 558 126 552 130 544 130 L 506 130 A 44 44 0 0 0 418 130 L 160 130 A 44 44 0 0 0 72 130 L 14 128 Z"
                fill="#fff"
                strokeWidth={3}
            />
            {/* vidros */}
            <path d="M 184 66 L 246 30 C 264 24 290 22 306 22 L 306 66 Z" fill={GLASS} strokeWidth={2} />
            <path d="M 314 66 L 314 22 C 340 21 372 21 388 24 C 410 32 434 48 450 64 Z" fill={GLASS} strokeWidth={2} />
            {/* portas */}
            <path d="M 176 68 L 172 128 M 310 66 L 310 128 M 456 66 C 450 90 440 112 426 128" fill="none" strokeWidth={1.8} />
            <path d="M 176 100 L 452 100" fill="none" strokeWidth={1} opacity={0.35} />
            <rect x={278} y={80} width={24} height={6} rx={3} fill={INK} stroke="none" />
            <rect x={414} y={80} width={24} height={6} rx={3} fill={INK} stroke="none" />
            {/* retrovisor */}
            <path d="M 188 66 L 176 54 L 198 52 L 202 64 Z" fill="#fff" strokeWidth={2} />
            {/* farol, lanterna, para-choques */}
            <path d="M 7 97 C 12 88 28 83 52 80 L 50 92 C 34 94 20 96 7 99 Z" fill={HEAD} strokeWidth={1.8} />
            <path d="M 556 84 L 536 74 L 533 92 L 557 97 Z" fill={TAIL} strokeWidth={1.8} />
            <path d="M 5 112 L 46 110 M 557 110 L 520 112" fill="none" strokeWidth={1.8} />
            {/* rodas */}
            {wheel(116)}
            {wheel(462)}
        </g>
    );
}

/** Carro visto de cima, frente para a esquerda (540 x 186). */
function TopView() {
    return (
        <g stroke={INK} strokeLinejoin="round" strokeLinecap="round">
            {/* pneus aparecendo nas laterais */}
            <g fill={TIRE} stroke="none">
                <rect x={92} y={-6} width={54} height={14} rx={5} />
                <rect x={92} y={178} width={54} height={14} rx={5} />
                <rect x={404} y={-6} width={54} height={14} rx={5} />
                <rect x={404} y={178} width={54} height={14} rx={5} />
            </g>
            <path
                d="M 32 30 C 42 9 82 4 122 4 L 446 4 C 496 4 524 12 532 36 L 534 150 C 524 174 496 182 446 182 L 122 182 C 82 182 42 177 32 156 C 18 128 18 58 32 30 Z"
                fill="#fff"
                strokeWidth={3}
            />
            {/* capô */}
            <path d="M 44 42 C 92 46 140 48 168 50 M 44 144 C 92 140 140 138 168 136" fill="none" strokeWidth={1.5} opacity={0.55} />
            {/* para-brisa, teto, vidro traseiro */}
            <path d="M 168 32 L 222 46 L 222 140 L 168 154 C 156 120 156 66 168 32 Z" fill={GLASS} strokeWidth={2} />
            <rect x={222} y={46} width={176} height={94} rx={12} fill="#fff" strokeWidth={2} />
            <path d="M 398 46 L 446 36 C 458 70 458 116 446 150 L 398 140 Z" fill={GLASS} strokeWidth={2} />
            {/* tampa traseira */}
            <path d="M 476 32 C 486 70 486 116 476 154" fill="none" strokeWidth={1.5} opacity={0.55} />
            {/* portas (emendas nas laterais) */}
            <path d="M 222 4 L 222 46 M 312 4 L 312 46 M 398 4 L 398 46 M 222 182 L 222 140 M 312 182 L 312 140 M 398 182 L 398 140" fill="none" strokeWidth={1.8} />
            {/* retrovisores */}
            <path d="M 178 4 L 170 -12 L 194 -12 L 198 4 Z M 178 182 L 170 198 L 194 198 L 198 182 Z" fill="#fff" strokeWidth={2} />
            {/* faróis e lanternas */}
            <path d="M 30 34 C 38 20 50 14 66 12 L 64 24 C 52 26 42 30 36 40 Z M 30 152 C 38 166 50 172 66 174 L 64 162 C 52 160 42 156 36 146 Z" fill={HEAD} strokeWidth={1.6} />
            <path d="M 532 38 L 516 18 L 512 30 L 528 46 Z M 532 148 L 516 168 L 512 156 L 528 140 Z" fill={TAIL} strokeWidth={1.6} />
        </g>
    );
}

/** Frente do carro (170 x 150). */
function FrontView() {
    return (
        <g stroke={INK} strokeLinejoin="round" strokeLinecap="round">
            <rect x={14} y={112} width={28} height={36} rx={6} fill={TIRE} stroke="none" />
            <rect x={128} y={112} width={28} height={36} rx={6} fill={TIRE} stroke="none" />
            <path d="M 10 120 L 12 78 C 14 66 24 60 36 58 L 134 58 C 146 60 156 66 158 78 L 160 120 C 160 128 154 134 146 134 L 24 134 C 16 134 10 128 10 120 Z" fill="#fff" strokeWidth={3} />
            <path d="M 40 58 L 52 20 C 54 14 60 12 66 12 L 104 12 C 110 12 116 14 118 20 L 130 58 Z" fill={GLASS} strokeWidth={2} />
            <path d="M 38 56 L 22 50 L 20 62 Z M 132 56 L 148 50 L 150 62 Z" fill="#fff" strokeWidth={2} />
            <rect x={18} y={70} width={38} height={14} rx={6} fill={HEAD} strokeWidth={1.8} />
            <rect x={114} y={70} width={38} height={14} rx={6} fill={HEAD} strokeWidth={1.8} />
            <rect x={62} y={70} width={46} height={16} rx={4} fill="#fff" strokeWidth={1.8} />
            <path d="M 66 76 L 104 76 M 66 81 L 104 81" strokeWidth={1.2} />
            <rect x={30} y={96} width={110} height={12} rx={5} fill="#fff" strokeWidth={1.8} />
            <rect x={66} y={114} width={38} height={11} rx={2} fill="#fff" strokeWidth={1.6} />
        </g>
    );
}

/** Traseira do carro (170 x 150). */
function RearView() {
    return (
        <g stroke={INK} strokeLinejoin="round" strokeLinecap="round">
            <rect x={14} y={112} width={28} height={36} rx={6} fill={TIRE} stroke="none" />
            <rect x={128} y={112} width={28} height={36} rx={6} fill={TIRE} stroke="none" />
            <path d="M 10 120 L 12 76 C 14 64 24 58 36 58 L 134 58 C 146 58 156 64 158 76 L 160 120 C 160 128 154 134 146 134 L 24 134 C 16 134 10 128 10 120 Z" fill="#fff" strokeWidth={3} />
            <path d="M 38 58 L 50 22 C 52 16 58 14 64 14 L 106 14 C 112 14 118 16 120 22 L 132 58 Z" fill={GLASS} strokeWidth={2} />
            <path d="M 36 56 L 20 50 L 18 62 Z M 134 56 L 150 50 L 152 62 Z" fill="#fff" strokeWidth={2} />
            <path d="M 16 68 L 50 68 L 46 86 L 18 86 Z M 154 68 L 120 68 L 124 86 L 152 86 Z" fill={TAIL} strokeWidth={1.8} />
            <path d="M 50 68 L 120 68" fill="none" strokeWidth={1.2} opacity={0.5} />
            <rect x={62} y={82} width={46} height={14} rx={2} fill="#fff" strokeWidth={1.8} />
            <rect x={24} y={108} width={122} height={14} rx={5} fill="#fff" strokeWidth={1.8} />
        </g>
    );
}

function CarViews() {
    const label = (x: number, y: number, t: string) => (
        <text x={x} y={y} textAnchor="middle" fontSize={15} fontWeight={700} letterSpacing={2} fill={INK} opacity={0.55}>
            {t}
        </text>
    );
    return (
        <g>
            {label(W2 / 2, 22, 'LADO DIREITO (PASSAGEIRO)')}
            {/* visto do lado do passageiro, a frente fica à direita */}
            <g transform={`translate(${W2 / 2 + 280} 34) scale(-1 1)`}>
                <SideView />
            </g>

            {label(105, 250, 'FRENTE')}
            <g transform="translate(20 262)">
                <FrontView />
            </g>
            {label(W2 / 2, 238, 'VISTA DE CIMA (FRENTE À ESQUERDA)')}
            <g transform="translate(230 262)">
                <TopView />
            </g>
            {label(895, 250, 'TRASEIRA')}
            <g transform="translate(810 262)">
                <RearView />
            </g>

            {label(W2 / 2, 484, 'LADO ESQUERDO (MOTORISTA)')}
            <g transform={`translate(${W2 / 2 - 280} 488)`}>
                <SideView />
            </g>
        </g>
    );
}

/* ---------------------------------------------------------------- v3 (atual) */
const W3 = 2000;
const H3 = 829;

/** Desenho técnico só em linhas (imagem em public/images), com o nome de cada vista. */
function CarLineArt() {
    // nome em cima de cada vista (a imagem já vem com as vistas recortadas e organizadas)
    const label = (x: number, y: number, t: string) => (
        <text x={x} y={y} textAnchor="middle" fontSize={28} fontWeight={700} letterSpacing={2} fill={INK} opacity={0.6}>
            {t}
        </text>
    );
    return (
        <g>
            <image href="/images/vistoria-carro.webp" x={0} y={0} width={W3} height={H3} preserveAspectRatio="xMidYMid meet" />
            {label(500, 32, 'LADO MOTORISTA')}
            {label(1500, 32, 'LADO PASSAGEIRO')}
            {label(275, 464, 'TRASEIRA')}
            {label(1000, 420, 'VISTA DE CIMA')}
            {label(1725, 478, 'FRENTE')}
        </g>
    );
}

/* ---------------------------------------------------------------- v1 (antigo) */
const W1 = 440;
const H1 = 250;

function LegacyCar() {
    return (
        <g color={INK}>
            <g fill="currentColor" fontSize="10" fontWeight="600" letterSpacing="1.5" opacity="0.55" textAnchor="middle">
                <text x="8" y={H1 / 2} transform={`rotate(-90 8 ${H1 / 2})`}>
                    FRENTE
                </text>
                <text x={W1 - 14} y={H1 / 2} transform={`rotate(90 ${W1 - 14} ${H1 / 2})`}>
                    TRASEIRA
                </text>
                <text x={W1 / 2} y="11">
                    LADO DIREITO (PASSAGEIRO)
                </text>
                <text x={W1 / 2} y={H1 - 3}>
                    LADO ESQUERDO (MOTORISTA)
                </text>
            </g>
            <g transform="translate(25 25)" fill="none" stroke="currentColor" strokeLinejoin="round" strokeLinecap="round">
                <g fill="currentColor" stroke="none" opacity="0.85">
                    <rect x="58" y="-6" width="46" height="14" rx="5" />
                    <rect x="58" y="192" width="46" height="14" rx="5" />
                    <rect x="290" y="-6" width="46" height="14" rx="5" />
                    <rect x="290" y="192" width="46" height="14" rx="5" />
                </g>
                <path d="M 22 52 Q 24 8 78 4 L 318 4 Q 372 8 376 52 L 376 148 Q 372 192 318 196 L 78 196 Q 24 192 22 148 Z" fill="#fff" strokeWidth="2.5" />
                <path d="M 14 46 Q 10 100 14 154" strokeWidth="5" />
                <path d="M 384 46 Q 388 100 384 154" strokeWidth="5" />
                <path d="M 118 30 L 152 46 L 152 154 L 118 170 Q 104 100 118 30 Z" strokeWidth="2" fill="currentColor" fillOpacity="0.08" />
                <rect x="152" y="46" width="118" height="108" rx="10" strokeWidth="1.5" />
                <path d="M 270 46 L 300 34 Q 312 100 300 166 L 270 154 Z" strokeWidth="2" fill="currentColor" fillOpacity="0.08" />
            </g>
        </g>
    );
}

/**
 * Qual desenho mostrar: sem marcas = o atual (3); marcas antigas sem versão = desenho só de cima (1);
 * senão, o desenho em que as marcas foram feitas (2 ou 3). Assim nenhuma marca muda de lugar.
 */
const versionOf = (damages: Damage[]): 1 | 2 | 3 => {
    if (!damages.length) return 3;
    if (damages.every((d) => !d.v)) return 1;
    return damages.find((d) => d.v)?.v === 2 ? 2 : 3;
};
const SIZE = { 1: [W1, H1, 11], 2: [W2, H2, 17], 3: [W3, H3, 32] } as const;

export function CarDiagramSvg({
    damages,
    className,
    onAdd,
    onRemove,
}: {
    damages: Damage[];
    className?: string;
    onAdd?: (x: number, y: number, v?: number) => void;
    onRemove?: (index: number) => void;
}) {
    const ref = useRef<SVGSVGElement>(null);
    const version = versionOf(damages);
    const [W, H, r] = SIZE[version];
    const legacy = version === 1;

    const click = (e: React.MouseEvent<SVGSVGElement>) => {
        if (!onAdd || !ref.current) return;
        const b = ref.current.getBoundingClientRect();
        const x = ((e.clientX - b.left) / b.width) * 100;
        const y = ((e.clientY - b.top) / b.height) * 100;
        onAdd(Math.round(x * 10) / 10, Math.round(y * 10) / 10, legacy ? undefined : version);
    };

    return (
        <svg
            ref={ref}
            viewBox={`0 0 ${W} ${H}`}
            className={cn('w-full select-none', onAdd && 'cursor-crosshair touch-manipulation', className)}
            onClick={click}
            role="img"
            aria-label="Diagrama do veículo para marcar avarias"
        >
            {version === 1 ? <LegacyCar /> : version === 2 ? <CarViews /> : <CarLineArt />}
            {damages.map((d, i) => {
                const cx = (d.x / 100) * W;
                const cy = (d.y / 100) * H;
                const meta = DAMAGE[d.type];
                return (
                    <g
                        key={i}
                        onClick={(e) => {
                            if (!onRemove) return;
                            e.stopPropagation();
                            onRemove(i);
                        }}
                        className={onRemove ? 'cursor-pointer' : undefined}
                    >
                        <circle cx={cx} cy={cy} r={r} fill={meta.color} stroke="#fff" strokeWidth={legacy ? 2 : r / 6} />
                        <text x={cx} y={cy + r * 0.36} textAnchor="middle" fontSize={r} fontWeight={800} fill="#fff">
                            {meta.letter}
                            {i + 1}
                        </text>
                    </g>
                );
            })}
        </svg>
    );
}

/** Editor de avarias: escolhe o tipo e toca no desenho. */
export function CarDiagramEditor({ value, onChange }: { value: Damage[]; onChange: (v: Damage[]) => void }) {
    const [type, setType] = useState<DamageType>('risco');

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Tipo de avaria">
                {(Object.keys(DAMAGE) as DamageType[]).map((t) => (
                    <button
                        key={t}
                        type="button"
                        role="radio"
                        aria-checked={type === t}
                        onClick={() => setType(t)}
                        className={cn(
                            'inline-flex h-11 items-center gap-2 rounded-[3px] px-3 text-[13px] font-semibold ring-1 transition md:h-8',
                            type === t ? 'bg-foreground text-background ring-foreground' : 'bg-card ring-border hover:bg-muted',
                        )}
                    >
                        <span
                            className="grid size-5 place-items-center rounded-full text-[11px] font-black text-white"
                            style={{ background: DAMAGE[t].color }}
                        >
                            {DAMAGE[t].letter}
                        </span>
                        {DAMAGE[t].label}
                    </button>
                ))}
            </div>

            {/* no celular o desenho fica maior e arrasta para o lado (tocar no lugar certo) */}
            <p className="text-muted-foreground text-[13px] md:hidden">Arraste o desenho para o lado para ver todas as vistas.</p>
            <div className="overflow-x-auto rounded-[4px] border border-[#d7dade] bg-white p-2 text-zinc-900">
                <CarDiagramSvg
                    className="min-w-[720px] md:min-w-0"
                    damages={value}
                    onAdd={(x, y, v) => onChange([...value, { x, y, type, ...(v ? { v } : {}) }])}
                    onRemove={(i) => onChange(value.filter((_, idx) => idx !== i))}
                />
            </div>

            <div className="text-muted-foreground flex items-center justify-between gap-2 text-sm">
                <span>Toque no desenho para marcar. Toque numa marca para apagar.</span>
                {value.length > 0 && (
                    <button
                        type="button"
                        className="text-foreground inline-flex h-11 items-center gap-1 px-2 font-semibold"
                        onClick={() => onChange(value.slice(0, -1))}
                    >
                        <Undo2 className="size-4" /> Desfazer
                    </button>
                )}
            </div>

            {value.length > 0 && (
                <ol className="grid gap-2 sm:grid-cols-2">
                    {value.map((d, i) => (
                        <li key={i} className="bg-card flex items-center gap-2 rounded-[3px] border border-[#d7dade] px-2.5 py-1.5">
                            <span
                                className="grid size-7 shrink-0 place-items-center rounded-full text-xs font-black text-white"
                                style={{ background: DAMAGE[d.type].color }}
                            >
                                {DAMAGE[d.type].letter}
                                {i + 1}
                            </span>
                            <input
                                className="placeholder:text-muted-foreground min-w-0 flex-1 bg-transparent text-[15px] outline-none"
                                placeholder={`${DAMAGE[d.type].label} — onde?`}
                                value={d.note ?? ''}
                                maxLength={120}
                                onChange={(e) => onChange(value.map((v, idx) => (idx === i ? { ...v, note: e.target.value } : v)))}
                            />
                        </li>
                    ))}
                </ol>
            )}
        </div>
    );
}

export function DamageLegend({ damages }: { damages: Damage[] }) {
    if (!damages.length) return <p className="text-muted-foreground text-sm">Nenhuma avaria marcada na entrada.</p>;
    return (
        <ol className="grid gap-1.5 text-sm sm:grid-cols-2">
            {damages.map((d, i) => (
                <li key={i} className="flex items-center gap-2">
                    <span
                        className="grid size-6 shrink-0 place-items-center rounded-full text-[10px] font-black text-white"
                        style={{ background: DAMAGE[d.type].color }}
                    >
                        {DAMAGE[d.type].letter}
                        {i + 1}
                    </span>
                    <span>
                        <b>{DAMAGE[d.type].label}</b>
                        {d.note ? ` — ${d.note}` : ''}
                    </span>
                </li>
            ))}
        </ol>
    );
}
