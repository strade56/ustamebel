// Xato matnini maydonga ulaydi (UX-08): `.text-danger` elementi bitta maydon bilan bir ota-ona ichida bo‘lsa,
// maydonga aria-describedby (va aria-invalid) qo‘yiladi. Input.vue o‘zi ulaydi — unga tegmaydi.
const CONTROLS = 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea';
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
    });

    root.querySelectorAll<HTMLElement>('.text-danger').forEach((err) => {
        if (!err.textContent?.trim() || err.closest('[data-err-skip]')) return;
        const controls = err.parentElement?.querySelectorAll<HTMLElement>(CONTROLS);
        if (controls?.length !== 1) return; // umumiy xato ro‘yxati: bitta maydonga bog‘lab bo‘lmaydi
        const control = controls[0];
        if (control.hasAttribute('aria-describedby') && !control.hasAttribute(MARK)) return; // Input.vue yoki qo‘lda ulangan
        err.id ||= `err-${++seq}`;
        control.setAttribute('aria-describedby', err.id);
        control.setAttribute(MARK, err.id);
        control.setAttribute('aria-invalid', 'true');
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
