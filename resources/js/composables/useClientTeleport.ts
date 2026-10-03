import { useMounted } from '@vueuse/core';
import type { ComputedRef, MaybeRefOrGetter } from 'vue';
import { computed, toValue } from 'vue';

/**
 * Inertia SSR does not inject teleported markup, so hydrating a Teleport into
 * <body> removes nodes owned by neighbouring Teleports. Render the picker
 * without a teleport until mounted, then re-mount it (via `key`) with one.
 */
export function useClientTeleport(teleportTo: MaybeRefOrGetter<string | boolean>): {
    key: ComputedRef<string>;
    teleport: ComputedRef<string | boolean>;
} {
    const isMounted = useMounted();

    return {
        key: computed(() => (isMounted.value ? 'client' : 'server')),
        teleport: computed(() => (isMounted.value ? toValue(teleportTo) : false)),
    };
}
