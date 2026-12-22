<script setup lang="ts">
defineProps<{ rows: { label: string; value: number; text?: string }[]; max?: number; tone?: 'sage' | 'pink' }>();
</script>

<template>
    <div class="grid gap-2.5">
        <div v-for="r in rows" :key="r.label" class="grid grid-cols-[minmax(90px,150px)_1fr_auto] items-center gap-2.5 text-sm">
            <span class="truncate">{{ r.label }}</span>
            <div class="h-2.5 overflow-hidden rounded-full bg-muted"><i class="block h-full rounded-full" :class="tone === 'pink' ? 'bg-[#d9a5b3]' : 'bg-primary/70'" :style="{ width: `${Math.min(100, Math.max(0, (r.value / (max ?? 100)) * 100))}%` }" /></div>
            <b class="tabular-nums">{{ r.text ?? r.value }}</b>
        </div>
    </div>
</template>
