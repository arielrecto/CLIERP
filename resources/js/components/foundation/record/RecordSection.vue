<script setup lang="ts">
defineProps<{ title: string }>();
</script>

<template>
    <section>
        <header class="mb-1 flex items-center justify-between gap-3 border-b pb-2">
            <h2 class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">{{ title }}</h2>
            <span class="text-xs font-medium text-primary underline underline-offset-2 [&_button]:underline"><slot name="action" /></span>
        </header>
        <slot />
    </section>
</template>
