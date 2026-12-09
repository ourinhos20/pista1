import { LucideIcon } from 'lucide-react';

export type Role = 'admin' | 'master' | 'balcao' | 'mecanico';

export interface Auth {
    user: User;
    can: { sensitive: boolean; master: boolean; admin: boolean };
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: { success?: string | null; error?: string | null };
    onlineNew: number;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: Role;
    avatar?: string;
    [key: string]: unknown; // This allows for additional properties...
}

export type OsStatus =
    | 'aguardando'
    | 'recebido'
    | 'diagnostico'
    | 'orcamento'
    | 'aprovacao'
    | 'pagamento'
    | 'pecas'
    | 'execucao'
    | 'pronto'
    | 'entregue'
    | 'cancelada';

export interface ClientData {
    id: number;
    name: string;
    document?: string | null;
    phone?: string | null;
    email?: string | null;
    address?: string | null;
    city?: string | null;
    notes?: string | null;
}

export interface VehicleData {
    id: number;
    client_id: number;
    plate: string;
    chassis?: string | null;
    brand?: string | null;
    model?: string | null;
    year?: string | null;
    engine?: string | null;
    color?: string | null;
    km?: number | null;
    title: string;
}

export type DamageType = 'risco' | 'amassado' | 'quebrado' | 'falta';

export type Damage = {
    x: number;
    y: number;
    type: DamageType;
    note?: string | null;
    /** versão do desenho (2 = carro em 5 vistas; sem versão = desenho antigo, só de cima) */
    v?: number;
};

export interface OsItem {
    id: number;
    type: 'servico' | 'peca';
    description: string;
    quantity: number;
    approval: 'aprovado' | 'recusado' | null;
    extra: boolean;
    unit_price?: number;
    total?: number;
}

export interface OsCard {
    id: number;
    number: string;
    status: OsStatus;
    scheduled_at: string | null;
    /** dia em que o carro volta para o serviço (o cliente aprovou, levou o carro e traz de volta) */
    return_at?: string | null;
    /** listas da agenda: esta linha é a volta do carro (e não a chegada agendada) */
    volta?: boolean;
    /** listas da agenda: horário que a OS ocupa no dia */
    agenda_at?: string | null;
    created_at: string | null;
    complaint: string | null;
    km_in: number | null;
    client: ClientData | null;
    vehicle: VehicleData | null;
    mechanic: { id: number; name: string } | null;
    total?: number;
    origin: 'balcao' | 'site' | 'bot';
    service_type: string | null;
    booking_kind?: 'orcamento' | 'diagnostico' | 'servico';
    /** agendamento do site ainda não confirmado pelo cliente no WhatsApp */
    confirmed?: boolean;
    status_since: string | null;
    inspected: boolean;
    work_done?: boolean;
    online_new: boolean;
}

export interface OsEvent {
    id: number;
    status: OsStatus | null;
    note: string | null;
    user: string | null;
    created_at: string;
}

export interface OsFull extends OsCard {
    fuel_level: number | null;
    diagnosis: string | null;
    notes: string | null;
    damages: Damage[];
    checklist: Record<string, boolean>;
    revision: Record<string, 'ok' | 'atencao' | 'trocar'>;
    checked_in_at: string | null;
    inspected_at: string | null;
    work_done_at?: string | null;
    inspected_by: string | null;
    approved_at: string | null;
    rejected_at: string | null;
    approval_name: string | null;
    approval_note: string | null;
    photos: Photo[];
    public_url?: string | null;
    delivered_at: string | null;
    items: OsItem[];
    events: OsEvent[];
    subtotal?: number;
    discount?: number;
    down_payment?: number;
    payment_method?: string | null;
    payment_link?: string | null;
    payments?: {
        id: number;
        amount: number;
        due_date: string;
        paid_at: string | null;
        payment_method: string | null;
        installment: number | null;
        installments: number | null;
    }[];
    paid_total?: number;
    billed_total?: number;
    costs?: { purchases: number };
}

export interface Photo {
    id: number;
    url: string;
    thumb: string;
    caption: string | null;
    show_to_client: boolean;
    uploaded_by: string | null;
    created_at: string | null;
    mine?: boolean;
}

export interface Shop {
    name: string;
    phone: string;
    instagram: string;
    address: string;
    document: string;
    terms: string;
}
