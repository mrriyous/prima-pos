<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const page = usePage();
const locations = computed(() => page.props.saas?.locations ?? []);
const activeLocation = computed(() => page.props.saas?.location ?? null);

function switchTo(locationId: number): void {
    if (locationId === activeLocation.value?.id) return;
    router.put(
        '/active-location',
        { location_id: locationId },
        { preserveScroll: true },
    );
}
</script>

<template>
    <DropdownMenu v-if="locations.length > 1">
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                class="border-sidebar-border text-sidebar-foreground hover:border-sidebar-primary/30 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground h-auto w-full justify-start gap-2.5 rounded-lg border bg-white/5 px-2.5 py-2.5 text-left shadow-none group-data-[collapsible=icon]:size-8 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0"
                :aria-label="`Lokasi aktif: ${activeLocation?.name ?? 'belum dipilih'}. Ganti lokasi`"
            >
                <span
                    class="bg-sidebar-primary text-sidebar-primary-foreground flex size-7 shrink-0 items-center justify-center rounded-lg group-data-[collapsible=icon]:size-6"
                >
                    <MapPin class="size-4" />
                </span>
                <span
                    class="min-w-0 flex-1 group-data-[collapsible=icon]:hidden"
                >
                    <span
                        class="text-sidebar-foreground/60 block text-[11px] font-medium"
                        >Lokasi aktif</span
                    >
                    <span class="block truncate text-sm font-semibold">{{
                        activeLocation?.name ?? 'Pilih lokasi'
                    }}</span>
                </span>
                <ChevronsUpDown
                    class="size-4 shrink-0 opacity-60 group-data-[collapsible=icon]:hidden"
                />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            class="w-64 rounded-xl p-1"
            align="start"
            side="bottom"
            :side-offset="6"
        >
            <DropdownMenuLabel
                class="text-muted-foreground px-2.5 py-1.5 text-xs font-medium"
            >
                Ganti lokasi aktif
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuItem
                v-for="location in locations"
                :key="location.id"
                class="flex cursor-pointer items-center gap-2.5 rounded-md px-2.5 py-2"
                @select="switchTo(location.id)"
            >
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium">{{
                        location.name
                    }}</span>
                    <span class="text-muted-foreground block text-xs">{{
                        location.code
                    }}</span>
                </span>
                <Check
                    v-if="location.id === activeLocation?.id"
                    class="text-primary size-4 shrink-0"
                />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
