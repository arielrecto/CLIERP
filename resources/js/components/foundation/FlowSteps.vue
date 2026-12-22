<script setup lang="ts">
defineProps<{ steps: { count: number | string; label: string; hot?: boolean; href?: string }[] }>();
</script>

<template>
    <div class="grid gap-2 [grid-template-columns:repeat(auto-fit,minmax(min(100%,120px),1fr))]" data-testid="flow">
        <component :is="s.href ? 'a' : 'div'" v-for="s in steps" :key="s.label" :href="s.href" class="rounded-xl border p-3 text-center" :class="s.hot ? 'bg-[#F3E1E6] dark:bg-[#4a3139]' : 'bg-muted/40'">
            <b class="block font-heading text-xl tabular-nums">{{ s.count }}</b>
            <span class="text-xs text-muted-foreground">{{ s.label }}</span>
        </component>
    </div>
</template>
