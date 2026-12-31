import type { OrderStatus } from '@/components/ui/Badge.vue';
import type { MasterSummary } from '@/components/ui/MasterCard.vue';

export type StageCode = 'advance' | 'measurement' | 'estimate' | 'production' | 'installation' | 'acceptance' | 'closed';
export type StageStatus = 'pending' | 'active' | 'awaiting_funding' | 'awaiting_confirmation' | 'confirmed' | 'disputed';

export interface OrderStage {
    code: StageCode;
    status: StageStatus;
    amount: number | null;
    settled: boolean; // puli nizo qarori bilan taqsimlangan
    due: string | null;
    done: string | null;
    funded: string | null;
    provider: 'payme' | 'click' | 'installment' | null;
    submittedAt: string | null;
    note: string | null;
    photos: string[];
    acts: { url: string; name: string | null }[];
}

export interface OrderDispute {
    id: number;
    number: string;
    stage: StageCode | null;
    reasons: string[];
    description: string;
    status: 'new' | 'reviewing' | 'resolved';
    openedAt: string;
    deadline: string;
    frozen: number;
    mine: boolean;
    ruling: { decision: string; refund: number; justification: string } | null;
    appealUntil: string | null;
    files: { url: string; video: boolean }[];
    events: { type: string; body: string | null; at: string; mine: boolean; photos: number; videos: number }[];
}

export interface Measurement {
    width: number;
    height: number;
    depth: number;
    skew: number | null;
    socket: number | null;
    plinth: number | null;
    skewWarn: boolean;
    note: string | null;
    signer: string | null;
    signedAt: string;
    signature: string | null;
    photos: { label: string; url: string }[];
}

export interface OrderCancel {
    free: boolean;
    refund: number;
    request: { mine: boolean; reason: string | null } | null;
}

export interface OrderView {
    id: number;
    number: string;
    status: OrderStatus;
    statusBefore: OrderStatus | null;
    role: 'buyer' | 'seller' | 'measurer' | 'moderator' | 'viewer';
    type: string;
    dims: string | null;
    doors: number | null;
    material: string | null;
    address: string;
    startedAt: string;
    deadline: string | null;
    daysLeft: number | null;
    isLate: boolean;
    total: number;
    reviewRating: number | null;
    warrantyMonths: number | null;
    warrantyUntil: string | null;
    warranty: {
        canClaim: boolean;
        claims: {
            id: number;
            status: 'open' | 'answered' | 'resolved';
            description: string;
            reply: string | null;
            photos: string[];
            date: string;
            due: string;
            escalated: boolean;
            canAnswer: boolean;
            canResolve: boolean;
            canEscalate: boolean;
        }[];
    };
    closedAt: string | null;
    durationDays: number | null;
    master: MasterSummary & { phone: string | null; experience: number | null };
    measurer: string | null;
    measurement: Measurement | null;
    cancel: OrderCancel | null;
    offersUrl: string | null;
    escrow: { released: number; escrow: number; upcoming: number; total: number };
    stages: OrderStage[];
    estimateNote: string | null;
    autoConfirm: string | null;
    actions: { pay: StageCode | null; revision: number | null; approveEstimate: boolean; confirm: 'production' | 'acceptance' | null; dispute: boolean };
    history: { at: string; text: string; amount: number | null; tone: 'success' | 'danger' | null }[];
    dispute: OrderDispute | null;
}
