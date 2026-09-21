import { toast, type ExternalToast } from 'vue-sonner';

export function notifySuccess(
    message: string,
    options: ExternalToast = {},
): void {
    toast.success('Berhasil', {
        ...options,
        description: options.description ?? message,
    });
}
