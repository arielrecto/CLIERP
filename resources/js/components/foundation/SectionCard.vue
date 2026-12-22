<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <section class="rounded-2xl border bg-card p-5">
        <header class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-heading text-lg font-semibold">{{ title }}</h2>
            <span v-if="subtitle" class="text-sm text-muted-foreground">{{ subtitle }}</span>
        </header>
        <slot />
    </section>
</template>
