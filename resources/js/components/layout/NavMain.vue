<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { ChevronRight } from "@lucide/vue";
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from "@/components/ui/collapsible";
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from "@/components/ui/sidebar";
import { useCurrentUrl } from "@/composables/useCurrentUrl";
import type { NavItem } from "@/types";
import { onMounted, reactive } from "vue";

const props = defineProps<{
    items: NavItem[];
}>();

const storageKey = "primapos-sidebar-sections";

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const { state } = useSidebar();

function itemActive(item: NavItem): boolean {
    if (item.children?.length) {
        return item.children.some((child) => child.href && isCurrentOrParentUrl(child.href));
    }
    return item.href ? isCurrentUrl(item.href) : false;
}

function childActive(href: NonNullable<NavItem["href"]>): boolean {
    return isCurrentOrParentUrl(href);
}

function firstChildHref(item: NavItem): string | null {
    const child = item.children?.find((entry) => entry.href);
    return child?.href ? String(child.href) : null;
}

const sectionOpen = reactive<Record<string, boolean>>({});

onMounted(() => {
    try {
        const stored = localStorage.getItem(storageKey);
        if (stored) Object.assign(sectionOpen, JSON.parse(stored));
    } catch {
        // Ignore unavailable or invalid browser storage.
    }

    for (const item of props.items) {
        if (item.children?.length && sectionOpen[item.title] === undefined) {
            sectionOpen[item.title] = itemActive(item);
        }
    }
});

function isGroupOpen(item: NavItem): boolean {
    return sectionOpen[item.title] ?? itemActive(item);
}

function setGroupOpen(item: NavItem, open: boolean): void {
    sectionOpen[item.title] = open;
    try {
        localStorage.setItem(storageKey, JSON.stringify(sectionOpen));
    } catch {
        // Navigation still works when browser storage is unavailable.
    }
}
</script>

<template>
    <SidebarGroup
        class="px-2.5 py-2 group-data-[collapsible=icon]:px-2 group-data-[collapsible=icon]:py-2"
    >
        <SidebarMenu class="gap-1 group-data-[collapsible=icon]:gap-y-3">
            <template v-for="item in items" :key="item.title">
                <SidebarMenuItem v-if="!item.children?.length">
                    <SidebarMenuButton
                        as-child
                        :is-active="itemActive(item)"
                        :tooltip="item.title"
                        class="h-auto w-full p-0"
                    >
                        <Link
                            :href="item.href!"
                            class="group/link relative flex w-full items-center gap-2.5 rounded-lg border px-2.5 py-2 transition-all duration-150"
                            :class="[
                                state === 'collapsed' ? 'justify-center px-2' : '',
                                itemActive(item)
                                    ? 'border-primary/40 bg-white/10'
                                    : 'border-transparent hover:bg-white/5',
                            ]"
                        >
                            <div
                                class="flex size-7 shrink-0 items-center justify-center rounded-md transition-all group-data-[collapsible=icon]:size-8"
                                :class="
                                    itemActive(item)
                                        ? 'bg-primary shadow-sm'
                                        : 'group-hover/link:bg-white/10'
                                "
                            >
                                <component
                                    :is="item.icon"
                                    class="size-4 text-white/70 transition-colors group-hover/link:text-white group-data-[collapsible=icon]:size-5"
                                    :class="itemActive(item) && 'text-white'"
                                />
                            </div>
                            <span
                                class="flex-1 text-sm font-medium text-white/80 transition-colors group-hover/link:text-white group-data-[collapsible=icon]:hidden"
                                :class="itemActive(item) && 'font-semibold text-white'"
                                >{{ item.title }}</span
                            >
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>

                <Collapsible
                    v-else
                    as-child
                    :open="isGroupOpen(item)"
                    @update:open="(open) => setGroupOpen(item, open)"
                    class="group/collapsible"
                >
                    <SidebarMenuItem>
                        <template v-if="state === 'collapsed'">
                            <SidebarMenuButton
                                as-child
                                :is-active="itemActive(item)"
                                :tooltip="item.title"
                                class="h-auto w-full p-0"
                            >
                                <Link
                                    :href="firstChildHref(item) ?? '#'"
                                    class="group/link relative flex w-full items-center justify-center rounded-lg border px-2 py-2 transition-all duration-150"
                                    :class="
                                        itemActive(item)
                                            ? 'border-primary/40 bg-white/10'
                                            : 'border-transparent hover:bg-white/5'
                                    "
                                >
                                    <div
                                        class="flex size-8 shrink-0 items-center justify-center rounded-md transition-all"
                                        :class="
                                            itemActive(item)
                                                ? 'bg-primary shadow-sm'
                                                : 'group-hover/link:bg-white/10'
                                        "
                                    >
                                        <component
                                            :is="item.icon"
                                            class="size-5 text-white/70 transition-colors group-hover/link:text-white"
                                            :class="itemActive(item) && 'text-white'"
                                        />
                                    </div>
                                </Link>
                            </SidebarMenuButton>
                        </template>
                        <template v-else>
                            <CollapsibleTrigger as-child>
                                <SidebarMenuButton
                                    :is-active="itemActive(item)"
                                    :tooltip="item.title"
                                    class="h-auto w-full rounded-lg border px-2.5 py-2 transition-all duration-150 hover:bg-white/5 data-[active=true]:border-primary/40 data-[active=true]:bg-white/10 data-[active=true]:hover:bg-white/10"
                                    :class="
                                        itemActive(item)
                                            ? 'border-primary/40 bg-white/10'
                                            : 'border-transparent'
                                    "
                                >
                                    <div
                                        class="flex size-7 shrink-0 items-center justify-center rounded-md transition-all"
                                        :class="
                                            itemActive(item)
                                                ? 'bg-primary shadow-sm'
                                                : 'group-hover/menu-button:bg-white/10'
                                        "
                                    >
                                        <component
                                            :is="item.icon"
                                            class="size-4 text-white/70 transition-colors"
                                            :class="itemActive(item) && 'text-white'"
                                        />
                                    </div>
                                    <span
                                        class="flex-1 text-left text-sm font-medium text-white/80"
                                        :class="itemActive(item) && 'font-semibold text-white'"
                                        >{{ item.title }}</span
                                    >
                                    <ChevronRight
                                        class="ml-auto size-4 text-white/50 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                                    />
                                </SidebarMenuButton>
                            </CollapsibleTrigger>
                            <CollapsibleContent>
                                <SidebarMenuSub
                                    class="relative mt-1 ml-4.5 border-l-2 border-white/20 py-0.5 pl-2"
                                >
                                    <SidebarMenuSubItem
                                        v-for="child in item.children"
                                        :key="child.title"
                                        class="relative"
                                    >
                                        <span
                                            v-if="child.href && childActive(child.href)"
                                            class="absolute top-1/2 -left-1.5 h-5 w-0.5 -translate-y-1/2 rounded-full bg-white"
                                        />
                                        <SidebarMenuSubButton
                                            as-child
                                            :is-active="
                                                child.href ? childActive(child.href) : false
                                            "
                                            class="h-8 pl-3 text-white/65 hover:bg-white/5 hover:text-white data-[active=true]:bg-white/10 data-[active=true]:font-semibold data-[active=true]:text-white"
                                        >
                                            <Link
                                                :href="child.href!"
                                                class="group/link flex items-center gap-2"
                                            >
                                                <component
                                                    v-if="child.icon"
                                                    :is="child.icon"
                                                    class="size-4 shrink-0 transition-colors"
                                                    :class="
                                                        child.href && childActive(child.href)
                                                            ? 'text-white'
                                                            : 'text-white/55 group-hover/link:text-white'
                                                    "
                                                />
                                                <span class="min-w-0 flex-1 truncate">
                                                    {{ child.title }}
                                                </span>
                                            </Link>
                                        </SidebarMenuSubButton>
                                    </SidebarMenuSubItem>
                                </SidebarMenuSub>
                            </CollapsibleContent>
                        </template>
                    </SidebarMenuItem>
                </Collapsible>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
