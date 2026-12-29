// Xato matnini maydonga ulaydi (UX-08): `.text-danger` elementi bitta maydon bilan bir ota-ona ichida bo‘lsa,
// maydonga aria-describedby (va aria-invalid) qo‘yiladi. Input.vue o‘zi ulaydi — unga tegmaydi.
// Aks holda xato eng yaqin guruhga (fieldset yoki role=group) ulanadi: data-invalid, fokus shu guruhga tushadi (UX-10).
const CONTROLS = 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea';
const FILES = 'input[type=file]:not([aria-hidden=true])';
const MARK = 'data-err-link';
let seq = 0;

export function linkErrors(root: ParentNode = document): void {
    // Yo‘qolgan xatoning izini tozalash
    root.querySelectorAll<HTMLElement>(`[${MARK}]`).forEach((c) => {
        const id = c.getAttribute(MARK) as string;
        if (root.querySelector(`#${id}`)) return;
        c.removeAttribute(MARK);
        c.removeAttribute('aria-describedby');
        c.removeAttribute('aria-invalid');
        if (c.hasAttribute('data-invalid')) {
            c.removeAttribute('data-invalid');
            c.removeAttribute('tabindex');
        }
    });

    root.querySelectorAll<HTMLElement>('.text-danger').forEach((err) => {
        if (!err.textContent?.trim() || err.closest('[data-err-skip]')) return;
        const only = (selector: string) => {
            const found = err.parentElement?.querySelectorAll<HTMLElement>(selector);
            return found?.length === 1 ? found[0] : null;
        };
        const field = only(CONTROLS) ?? (err.parentElement?.querySelector(CONTROLS) ? null : only(FILES));
        const control = field ?? err.closest<HTMLElement>('fieldset, [role=group]');
        if (!control) return; // umumiy xato ro‘yxati: bitta maydonga bog‘lab bo‘lmaydi
        if (control.hasAttribute('aria-describedby') && !control.hasAttribute(MARK)) return; // Input.vue yoki qo‘lda ulangan
        err.id ||= `err-${++seq}`;
        control.setAttribute('aria-describedby', err.id);
        control.setAttribute(MARK, err.id);
        if (field) {
            control.setAttribute('aria-invalid', 'true');
        } else if (!control.querySelector('[aria-invalid=true]')) {
            // aria-invalid guruh rollariga ruxsat etilmagan
            control.setAttribute('data-invalid', '');
            control.tabIndex = -1;
        }
    });
}

export function watchErrors(): void {
    let queued = false;
    const run = () => {
        queued = false;
        linkErrors();
    };
    new MutationObserver(() => {
        if (!queued) {
            queued = true;
            requestAnimationFrame(run);
        }
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
    run();
}
