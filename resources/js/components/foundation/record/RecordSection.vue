<script setup lang="ts">
defineProps<{ title: string }>();
</script>

<template>
    <section>
        <header class="mb-3 flex items-center justify-between gap-3 border-b pb-3">
            <h2 class="text-base font-semibold uppercase tracking-wide text-muted-foreground">{{ title }}</h2>
            <span class="text-sm font-medium text-primary underline underline-offset-2 [&_button]:underline"><slot name="action" /></span>
        </header>
        <slot />
    </section>
</template>
