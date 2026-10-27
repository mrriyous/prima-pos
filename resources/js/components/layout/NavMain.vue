<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';
import { onMounted, reactive, watch } from 'vue';

const props = defineProps<{
    items: NavItem[];
}>();

const storageKey = 'primapos-sidebar-sections';

const page = usePage();
const { state } = useSidebar();

type NavTarget = {
    path: string;
    panel: string | null;
};

function normalizePath(path: string): string {
    if (path.length > 1 && path.endsWith('/')) {
        return path.slice(0, -1);
    }

    return path;
}

function navTarget(href: NavItem['href']): NavTarget | null {
    if (!href) {
        return null;
    }

    const url = toUrl(href);
    if (!url) {
        return null;
    }

    const parsed = url.startsWith('http')
        ? new URL(url)
        : new URL(url, 'http://localhost');

    return {
        path: normalizePath(parsed.pathname),
        panel: parsed.searchParams.get('panel'),
    };
}

function currentTarget(): NavTarget {
    const parsed = new URL(page.url, 'http://localhost');

    return {
        path: normalizePath(parsed.pathname),
        panel: parsed.searchParams.get('panel'),
    };
}

function targetMatches(target: NavTarget, current: NavTarget): boolean {
    if (target.panel) {
        return current.path === target.path && current.panel === target.panel;
    }

    if (current.path === target.path) {
        return current.panel === null;
    }

    return current.path.startsWith(`${target.path}/`);
}

function activeChild(item: NavItem): NavItem | null {
    const current = currentTarget();
    let match: NavItem | null = null;
    let matchLength = -1;

    for (const child of item.children ?? []) {
        const target = navTarget(child.href);
        if (
            !target ||
            !targetMatches(target, current) ||
            target.path.length <= matchLength
        ) {
            continue;
        }

        match = child;
        matchLength = target.path.length;
    }

    return match;
}

function sameTarget(left: NavTarget | null, right: NavTarget | null): boolean {
    return (
        left !== null &&
        right !== null &&
        left.path === right.path &&
        left.panel === right.panel
    );
}

function itemActive(item: NavItem): boolean {
    if (item.children?.length) {
        return activeChild(item) !== null;
    }

    const target = navTarget(item.href);
    return target ? targetMatches(target, currentTarget()) : false;
}

function childActive(item: NavItem, child: NavItem): boolean {
    return sameTarget(
        navTarget(activeChild(item)?.href),
        navTarget(child.href),
    );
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

    revealActiveSection();
});

function persistSections(): void {
    try {
        localStorage.setItem(storageKey, JSON.stringify(sectionOpen));
    } catch {
        // Navigation still works when browser storage is unavailable.
    }
}

function revealActiveSection(): void {
    let changed = false;

    for (const item of props.items) {
        if (
            item.children?.length &&
            itemActive(item) &&
            sectionOpen[item.title] !== true
        ) {
            sectionOpen[item.title] = true;
            changed = true;
        }
    }

    if (changed) {
        persistSections();
    }
}

function isGroupOpen(item: NavItem): boolean {
    return sectionOpen[item.title] ?? itemActive(item);
}

function setGroupOpen(item: NavItem, open: boolean): void {
    sectionOpen[item.title] = open;
    persistSections();
}

watch(
    () => page.url,
    () => {
        revealActiveSection();
    },
);
</script>

<template>
    <SidebarGroup
        class="px-2.5 py-3 group-data-[collapsible=icon]:px-2 group-data-[collapsible=icon]:py-3"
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
                                state === 'collapsed'
                                    ? 'justify-center px-2'
                                    : '',
                                itemActive(item)
                                    ? 'border-sidebar-primary/25 bg-sidebar-primary/10'
                                    : 'border-transparent hover:bg-white/5',
                            ]"
                        >
                            <div
                                class="flex size-7 shrink-0 items-center justify-center rounded-md transition-all group-data-[collapsible=icon]:size-8"
                                :class="
                                    itemActive(item)
                                        ? 'bg-sidebar-primary text-sidebar-primary-foreground'
                                        : 'group-hover/link:bg-white/10'
                                "
                            >
                                <component
                                    :is="item.icon"
                                    class="size-4 transition-colors group-data-[collapsible=icon]:size-5"
                                    :class="
                                        itemActive(item)
                                            ? 'text-sidebar-primary-foreground'
                                            : 'text-white/65 group-hover/link:text-white'
                                    "
                                />
                            </div>
                            <span
                                class="flex-1 text-sm font-medium text-white/80 transition-colors group-hover/link:text-white group-data-[collapsible=icon]:hidden"
                                :class="
                                    itemActive(item) &&
                                    'text-sidebar-primary font-semibold'
                                "
                                >{{ item.title }}</span
                            >
                            <span
                                v-if="item.badge"
                                class="shrink-0 rounded-md bg-white/10 px-1.5 py-0.5 text-xs leading-none font-medium text-white/70 group-data-[collapsible=icon]:hidden"
                                >{{ item.badge }}</span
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
                                            ? 'border-sidebar-primary/25 bg-sidebar-primary/10'
                                            : 'border-transparent hover:bg-white/5'
                                    "
                                >
                                    <div
                                        class="flex size-8 shrink-0 items-center justify-center rounded-md transition-all"
                                        :class="
                                            itemActive(item)
                                                ? 'bg-sidebar-primary text-sidebar-primary-foreground'
                                                : 'group-hover/link:bg-white/10'
                                        "
                                    >
                                        <component
                                            :is="item.icon"
                                            class="size-5 transition-colors"
                                            :class="
                                                itemActive(item)
                                                    ? 'text-sidebar-primary-foreground'
                                                    : 'text-white/65 group-hover/link:text-white'
                                            "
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
                                    class="data-[active=true]:border-sidebar-primary/25 data-[active=true]:bg-sidebar-primary/10 data-[active=true]:hover:bg-sidebar-primary/10 h-auto w-full rounded-lg border px-2.5 py-2 transition-all duration-150 hover:bg-white/5"
                                    :class="
                                        itemActive(item)
                                            ? 'border-sidebar-primary/25 bg-sidebar-primary/10'
                                            : 'border-transparent'
                                    "
                                >
                                    <div
                                        class="flex size-7 shrink-0 items-center justify-center rounded-md transition-all"
                                        :class="
                                            itemActive(item)
                                                ? 'bg-sidebar-primary text-sidebar-primary-foreground'
                                                : 'group-hover/menu-button:bg-white/10'
                                        "
                                    >
                                        <component
                                            :is="item.icon"
                                            class="size-4 transition-colors"
                                            :class="
                                                itemActive(item)
                                                    ? 'text-sidebar-primary-foreground'
                                                    : 'text-white/65'
                                            "
                                        />
                                    </div>
                                    <span
                                        class="flex-1 text-left text-sm font-medium text-white/80"
                                        :class="
                                            itemActive(item) &&
                                            'text-sidebar-primary font-semibold'
                                        "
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
                                            v-if="childActive(item, child)"
                                            class="bg-sidebar-primary absolute top-1/2 -left-1.5 h-5 w-0.5 -translate-y-1/2 rounded-full"
                                        />
                                        <SidebarMenuSubButton
                                            as-child
                                            :is-active="
                                                childActive(item, child)
                                            "
                                            class="data-[active=true]:bg-sidebar-primary/10 data-[active=true]:text-sidebar-primary h-8 pl-3 text-white/65 hover:bg-white/5 hover:text-white data-[active=true]:font-semibold"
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
                                                        childActive(item, child)
                                                            ? 'text-sidebar-primary'
                                                            : 'text-white/55 group-hover/link:text-white'
                                                    "
                                                />
                                                <span
                                                    class="min-w-0 flex-1 truncate"
                                                >
                                                    {{ child.title }}
                                                </span>
                                                <span
                                                    v-if="child.badge"
                                                    class="shrink-0 rounded-md bg-white/10 px-1.5 py-0.5 text-xs leading-none font-medium text-white/70"
                                                    >{{ child.badge }}</span
                                                >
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
