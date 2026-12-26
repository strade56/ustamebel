// O‘lchovchi dalolatnomasi uchun offline navbat: internet yo‘q bo‘lsa IndexedDB’da saqlanadi, tarmoq qaytganda yuboriladi.
// Mantiq (flush) saqlash va yuborishdan ajratilgan — Node’da sinaladi.

export interface QueueItem {
    id: string;
    orderId: number;
    fields: Record<string, string>;
    files: Record<string, Blob>;
    createdAt: number;
    /** Server rad etgan (422/404/403): qayta yuborilmaydi, o‘lchovchiga ko‘rsatiladi */
    error?: string;
}

export interface QueueStore {
    all(): Promise<QueueItem[]>;
    put(item: QueueItem): Promise<void>;
    remove(id: string): Promise<void>;
}

export type SendResult = { status: 'sent' } | { status: 'retry' } | { status: 'rejected'; message: string };
export type Sender = (item: QueueItem) => Promise<SendResult>;

/** Navbatdagi yuborilmaganlarni ketma-ket yuboradi. Birinchi "retry" (tarmoq yo‘q) da to‘xtaydi. */
export async function flush(store: QueueStore, send: Sender): Promise<{ sent: number; rejected: number; pending: number }> {
    let sent = 0;
    let rejected = 0;
    const items = (await store.all()).filter((i) => !i.error).sort((a, b) => a.createdAt - b.createdAt);
    for (const item of items) {
        const r = await send(item);
        if (r.status === 'retry') break;
        if (r.status === 'sent') {
            await store.remove(item.id);
            sent++;
        } else {
            await store.put({ ...item, error: r.message });
            rejected++;
        }
    }
    const pending = (await store.all()).filter((i) => !i.error).length;

    return { sent, rejected, pending };
}

/** Server javobini natijaga: 200/201 — yuborildi; 409 — buyurtma allaqachon o‘lchangan (qayta yuborish foydasiz); 4xx — rad; qolgani — keyinroq. */
export function classify(status: number, message = ''): SendResult {
    if (status === 200 || status === 201) return { status: 'sent' };
    // 413: fayl server chegarasidan katta — qayta yuborish foydasiz va navbatdagi qolganlarni to‘xtatib qo‘yardi (UX-101)
    if ([403, 404, 409, 413, 422].includes(status)) return { status: 'rejected', message: message || String(status) };

    return { status: 'retry' }; // 401/419 (sessiya), 5xx, tarmoq
}

export function idbStore(name = 'ustamebel-measurer'): QueueStore {
    const open = () =>
        new Promise<IDBDatabase>((resolve, reject) => {
            const req = indexedDB.open(name, 1);
            req.onupgradeneeded = () => req.result.createObjectStore('reports', { keyPath: 'id' });
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    const run = async <T>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> => {
        const db = await open();
        return new Promise<T>((resolve, reject) => {
            const tx = db.transaction('reports', mode);
            const req = fn(tx.objectStore('reports'));
            // Xotira to‘lganda xato commit paytida chiqadi: so‘rov emas, tranzaksiya tugashi kutiladi (UX-106)
            tx.oncomplete = () => resolve(req.result);
            tx.onabort = () => reject(tx.error);
        });
    };

    return {
        all: () => run('readonly', (s) => s.getAll() as IDBRequest<QueueItem[]>),
        put: async (item) => void (await run('readwrite', (s) => s.put(item))),
        remove: async (id) => void (await run('readwrite', (s) => s.delete(id))),
    };
}

function cookie(name: string): string {
    const m = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));

    return m ? decodeURIComponent(m[1]) : '';
}

/** Haqiqiy yuborish: multipart POST (Laravel JSON javob). */
export const httpSender: Sender = async (item) => {
    const body = new FormData();
    for (const [k, v] of Object.entries(item.fields)) body.append(k, v);
    for (const [k, v] of Object.entries(item.files)) body.append(k, v, `${k.replace(/\W+/g, '-')}.${v.type === 'image/png' ? 'png' : 'jpg'}`);
    try {
        const res = await fetch(`/olchovchi/buyurtma/${item.orderId}/dalolatnoma`, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') },
        });
        const json = res.ok ? null : await res.json().catch(() => null);

        return classify(res.status, json?.message ?? '');
    } catch {
        return { status: 'retry' };
    }
};

export const newId = (): string => (crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);
