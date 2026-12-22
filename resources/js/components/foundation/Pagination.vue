<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{ page: Pick<Paginated<unknown>, 'links' | 'last_page'> }>();
</script>

<template>
    <nav v-if="page.last_page > 1" class="flex flex-wrap gap-1" aria-label="Pagination">
        <template v-for="(l, i) in page.links" :key="i">
            <Link v-if="l.url" :href="l.url" preserve-state class="rounded-md border px-3 py-1 text-sm" :class="l.active ? 'bg-primary text-primary-foreground' : 'bg-card'" v-html="l.label" />
            <span v-else class="rounded-md border px-3 py-1 text-sm opacity-50" v-html="l.label" />
        </template>
    </nav>
</template>
