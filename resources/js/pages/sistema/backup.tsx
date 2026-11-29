import { ask } from '@/components/ask-dialog';
import { Block, Field, Grid, ReadOnly, Tool, type Col } from '@/components/erp';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, router } from '@inertiajs/react';
import { CloudUpload, DatabaseBackup, Download, Unplug } from 'lucide-react';
import { useState } from 'react';

type Copy = { name: string; size: number; date: string };
type Status = { at?: string; ok?: boolean; file?: string; size?: number; drive?: 'ok' | 'erro' | 'desligado'; photos?: number; error?: string };
type Drive = { configured: boolean; connected: boolean; email: string | null; redirect: string };

const when = (iso?: string) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—');

function size(bytes?: number) {
    if (!bytes) return '—';
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB`;
}

const btn =
    'inline-flex h-11 items-center gap-1.5 rounded-xl border px-3.5 text-[14px] font-semibold whitespace-nowrap md:h-8 md:rounded-md md:px-2.5 md:text-[13px] [&_svg]:size-4';

export default function Backup({ copies, status, keep, hour, drive }: { copies: Copy[]; status: Status; keep: number; hour: string; drive: Drive }) {
    const [running, setRunning] = useState(false);

    const runNow = () =>
        router.post(route('backup.run'), {}, { preserveScroll: true, onStart: () => setRunning(true), onFinish: () => setRunning(false) });

    const disconnect = async () => {
        const ok = await ask('Os backups continuam sendo feitos no servidor, mas param de ir para o Google Drive. O que já está lá não é apagado.', {
            title: 'Desconectar o Google Drive?',
            okLabel: 'Desconectar',
            danger: true,
        });
        if (ok) router.delete(route('backup.google.disconnect'), { preserveScroll: true });
    };

    const driveLabel = !drive.connected
        ? 'Não conectado'
        : status.drive === 'ok'
          ? `Enviado${status.photos ? ` (+${status.photos} foto${status.photos > 1 ? 's' : ''})` : ''}`
          : status.drive === 'erro'
            ? 'Não enviado'
            : 'Conectado';

    const cols: Col<Copy>[] = [
        { label: 'Data', render: (r) => <span className="font-semibold tabular-nums">{when(r.date)}</span>, className: 'w-44' },
        { label: 'Tamanho', render: (r) => size(r.size), className: 'w-28', align: 'right' },
        { label: 'Arquivo', render: (r) => <span className="text-zinc-500">{r.name}</span>, hide: 'md' },
        {
            label: '',
            className: 'w-28',
            align: 'right',
            render: (r) => (
                <a
                    href={route('backup.download', r.name)}
                    download
                    className={cn(
                        btn,
                        'border-[#dfe2e6] bg-white text-zinc-800 hover:bg-zinc-50 md:border-[#c9cdd3] dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100',
                    )}
                >
                    <Download /> Baixar
                </a>
            ),
        },
    ];

    return (
        <AppLayout
            title="Backup"
            toolbar={
                <Tool
                    primary
                    icon={<DatabaseBackup />}
                    label={running ? 'Fazendo backup…' : 'Fazer backup agora'}
                    onClick={runNow}
                    disabled={running}
                />
            }
        >
            <Head title="Backup" />
            <div className="grid gap-3">
                <Block title="Situação">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <Field label="Último backup">
                            <ReadOnly className={cn(status.at && (status.ok ? 'text-green-700' : 'text-[#b51f1f]'))}>
                                {status.at ? `${when(status.at)} · ${status.ok ? 'OK' : 'com problema'}` : 'Ainda não foi feito'}
                            </ReadOnly>
                        </Field>
                        <Field label="Tamanho">
                            <ReadOnly>{size(status.size)}</ReadOnly>
                        </Field>
                        <Field label="Google Drive">
                            <ReadOnly className={cn(status.drive === 'erro' && 'text-[#b51f1f]')}>{driveLabel}</ReadOnly>
                        </Field>
                        <Field label="Automático">
                            <ReadOnly>Todo dia às {hour}</ReadOnly>
                        </Field>
                    </div>
                    {status.error && (
                        <p className="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13px] text-[#b51f1f]">{status.error}</p>
                    )}
                    <p className="text-muted-foreground mt-3 text-[13px]">
                        O backup guarda tudo do sistema: clientes, carros, OS, orçamentos, compras e financeiro. Ficam as últimas {keep} cópias.
                    </p>
                </Block>

                <Block title="Google Drive">
                    {!drive.configured ? (
                        <div className="grid gap-2 text-[13px]">
                            <p>
                                O envio automático para o Google Drive é ligado na publicação do sistema (é preciso registrar o sistema no Google uma
                                vez; o passo a passo está no guia de publicação).
                            </p>
                            <p className="text-muted-foreground">Enquanto isso, use "Baixar" abaixo e guarde o arquivo no Drive ou num pendrive.</p>
                            <Field label="Endereço de retorno (para o registro no Google)">
                                <ReadOnly className="font-mono text-[12px]">{drive.redirect}</ReadOnly>
                            </Field>
                        </div>
                    ) : drive.connected ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-[13px]">
                            <p>
                                Conectado{drive.email ? ` à conta ${drive.email}` : ''}. Cada backup vai sozinho para a pasta <b>Pista1 Backup</b>,
                                com as fotos das OS.
                            </p>
                            <button
                                type="button"
                                onClick={disconnect}
                                className={cn(btn, 'border-[#dfe2e6] bg-white text-[#b51f1f] hover:bg-red-50 md:border-[#c9cdd3]')}
                            >
                                <Unplug /> Desconectar
                            </button>
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-[13px]">
                            <p>
                                Entre com a conta Google da oficina. O sistema só enxerga a pasta <b>Pista1 Backup</b> que ele mesmo cria; não lê nem
                                mexe no resto do Drive.
                            </p>
                            <a
                                href={route('backup.google')}
                                className={cn(btn, 'border-[#c42525] bg-[#d42a2a] text-white shadow-sm hover:bg-[#c02424]')}
                            >
                                <CloudUpload /> Conectar Google Drive
                            </a>
                        </div>
                    )}
                </Block>

                <Block title="Cópias guardadas no servidor" bodyClassName="p-0">
                    <Grid
                        cols={cols}
                        rows={copies}
                        rowKey={(r) => r.name}
                        empty='Nenhuma cópia ainda. Clique em "Fazer backup agora".'
                        footer={<span>{copies.length} cópia(s) · para restaurar, veja o LEIA-ME dentro do arquivo</span>}
                    />
                </Block>
            </div>
        </AppLayout>
    );
}
