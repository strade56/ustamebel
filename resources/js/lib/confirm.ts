import { reactive } from 'vue';

// confirm()/prompt() o‘rniga: ConfirmHost.vue (<dialog>) ko‘rsatadi; Esc/Bekor — false/null.
interface State {
    open: boolean;
    message: string;
    input: boolean;
    value: string;
    resolve: ((v: string | boolean | null) => void) | null;
}
export const dialog = reactive<State>({ open: false, message: '', input: false, value: '', resolve: null });

function show(message: string, input: boolean) {
    return new Promise<string | boolean | null>((resolve) => {
        dialog.resolve?.(input ? null : false);
        Object.assign(dialog, { open: true, message, input, value: '', resolve });
    });
}

export const ask = (message: string) => show(message, false) as Promise<boolean>;
export const askText = (message: string) => show(message, true) as Promise<string | null>;

export function settle(ok: boolean) {
    const done = dialog.resolve;
    dialog.resolve = null;
    dialog.open = false;
    done?.(dialog.input ? (ok ? dialog.value.trim() || null : null) : ok);
}
