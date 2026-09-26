import { shallowRef } from 'vue';

export type ConfirmDialogVariant = 'destructive' | 'default';

export type ConfirmDialogOptions = {
    title: string;
    description?: string;
    warning?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    variant?: ConfirmDialogVariant;
    confirmDisabled?: boolean;
};

type ConfirmDialogState = ConfirmDialogOptions & {
    open: boolean;
};

type ConfirmResolver = (confirmed: boolean) => void;

const state = shallowRef<ConfirmDialogState>({
    open: false,
    title: '',
});

let resolver: ConfirmResolver | null = null;

function settle(confirmed: boolean): void {
    state.value = { ...state.value, open: false };
    resolver?.(confirmed);
    resolver = null;
}

export function confirmDialog(options: ConfirmDialogOptions): Promise<boolean> {
    if (resolver) {
        settle(false);
    }

    state.value = {
        open: true,
        title: options.title,
        description: options.description,
        warning: options.warning,
        confirmLabel: options.confirmLabel ?? 'Lanjutkan',
        cancelLabel: options.cancelLabel ?? 'Batal',
        variant: options.variant ?? 'destructive',
        confirmDisabled: options.confirmDisabled ?? false,
    };

    return new Promise<boolean>((resolve) => {
        resolver = resolve;
    });
}

export function useConfirmDialogHost() {
    return {
        state,
        confirm: () => settle(true),
        cancel: () => settle(false),
    };
}
