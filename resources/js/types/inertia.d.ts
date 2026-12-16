import type { Locale } from '@/lib/format';

export interface AuthUser {
    id: number;
    name: string | null;
    phone: string;
    initials: string;
    roles: string[];
}

export interface SharedProps {
    locale: Locale;
    auth: { user: AuthUser | null };
    flash: { status?: string | null; error?: string | null };
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
