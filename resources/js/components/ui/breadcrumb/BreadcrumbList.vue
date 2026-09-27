<script lang="ts" setup>
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <ol
    data-slot="breadcrumb-list"
    :class="cn('text-muted-foreground flex flex-nowrap items-center gap-1.5 overflow-x-auto overflow-y-hidden text-sm sm:gap-2.5 [scrollbar-width:thin] [-webkit-overflow-scrolling:touch]', props.class)"
  >
    <slot />
  </ol>
</template>
