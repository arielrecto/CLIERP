<script setup lang="ts">
import { LayoutGrid, Table2 } from '@lucide/vue';
import type { ViewMode } from '@/composables/useViewMode';

const mode = defineModel<ViewMode>({ required: true });
</script>

<template>
    <div class="inline-flex rounded-md border bg-card p-0.5" role="group" aria-label="View">
        <button type="button" class="inline-flex h-8 items-center gap-1 rounded px-2 text-sm" :class="mode === 'table' ? 'bg-accent font-medium' : 'text-muted-foreground'" :aria-pressed="mode === 'table'" @click="mode = 'table'"><Table2 class="size-4" /> Table</button>
        <button type="button" class="inline-flex h-8 items-center gap-1 rounded px-2 text-sm" :class="mode === 'cards' ? 'bg-accent font-medium' : 'text-muted-foreground'" :aria-pressed="mode === 'cards'" @click="mode = 'cards'"><LayoutGrid class="size-4" /> Cards</button>
    </div>
</template>
