<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ testid?: string; value: string; label: string; note?: string; icon?: Component; warn?: boolean; tone?: 'pink' | 'sage' }>();
</script>

<template>
    <div class="rounded-2xl border bg-card p-5" data-testid="kpi">
        <div class="flex items-center gap-3">
            <span v-if="icon" class="grid size-10 shrink-0 place-items-center rounded-xl" :class="tone === 'pink' ? 'bg-[#F3E1E6] text-[#8a4b5c] dark:bg-[#4a3139] dark:text-[#e9c9d2]' : 'bg-primary/15 text-primary'"><component :is="icon" class="size-5" /></span>
            <span class="font-heading text-2xl font-semibold tabular-nums" :data-testid="testid ?? 'kpi-value'">{{ value }}</span>
        </div>
        <p class="mt-2 text-sm text-muted-foreground">{{ label }}</p>
        <p v-if="note" class="mt-1 text-xs" :class="warn ? 'text-destructive' : 'text-primary'">{{ note }}</p>
    </div>
</template>
