<script setup lang="ts">
import { computed } from 'vue';
import { label } from '@/lib/format';

const props = defineProps<{ status: string }>();

const tone = computed(
    () =>
        ({
            active: 'bg-primary/15 text-primary',
            open: 'bg-primary/15 text-primary',
            enabled: 'bg-primary/15 text-primary',
            closed: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            inactive: 'bg-muted text-muted-foreground',
            locked: 'bg-destructive/15 text-destructive',
        })[props.status] ?? 'bg-muted text-muted-foreground',
);
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium" :class="tone">{{ label(status) }}</span>
</template>
