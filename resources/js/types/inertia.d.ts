import type { Locale } from '@/lib/format';

export interface AuthUser {
    id: number;
    name: string | null;
    phone: string;
    initials: string;
    roles: string[];
}

export interface SellerShared {
    name: string;
    plan: 'free' | 'standard' | 'pro';
    verified: boolean;
    telegram: boolean;
    counts: { requests?: number; orders?: number; messages?: number };
}

export interface SharedProps {
    locale: Locale;
    auth: { user: AuthUser | null };
    flash: { status?: string | null; error?: string | null };
    unread: number;
    seller: SellerShared | null;
    captchaKey: string | null;
    admin: { counts: { verification: number; disputes: number; refunds?: number } } | null;
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
