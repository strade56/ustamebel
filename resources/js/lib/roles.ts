/** Usta uchun kabinet, xaridor va mehmon uchun ariza; xodim va o‘lchovchi ariza bera olmaydi (server 403). */
export function masterLink(roles: string[] = []): '/usta/sorovlar' | '/usta-bolish' | null {
    if (roles.includes('seller')) return '/usta/sorovlar';
    return roles.some((r) => ['moderator', 'admin', 'measurer'].includes(r)) ? null : '/usta-bolish';
}
