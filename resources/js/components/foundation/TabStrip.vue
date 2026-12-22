<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Pill tabs that link between a module's pages, like the prototype's per-module tab strip.
const props = defineProps<{ tabs: { label: string; href: string }[] }>();
const path = computed(() => new URL(usePage().url, 'http://x').pathname);
const on = (href: string) => path.value === href;
void props;
</script>

<template>
    <nav class="flex flex-wrap gap-1.5" aria-label="Section">
        <Link
            v-for="t in tabs"
            :key="t.href"
            :href="t.href"
            class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm transition-colors"
            :class="on(t.href) ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent'"
            :aria-current="on(t.href) ? 'page' : undefined"
        >{{ t.label }}</Link>
    </nav>
</template>
