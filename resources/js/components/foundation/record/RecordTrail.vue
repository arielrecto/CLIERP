<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';

/**
 * Where a document sits in its process (RFQ → Purchase order → Bill, Quotation → Sales order → Invoice, …).
 * Shown top right, level with the breadcrumb, on every document page. Reached steps link to their documents,
 * the page's own step is filled, and steps not reached yet are dashed.
 */
export type TrailStep = { key: string; label: string; docs: { number: string; href: string }[] };
defineProps<{ steps: TrailStep[]; current: string }>();
</script>

<template>
    <nav aria-label="Document flow" data-testid="trail">
        <ol class="flex flex-wrap items-center gap-1 text-xs">
            <li v-for="(s, i) in steps" :key="s.key" class="flex items-center gap-1">
                <ChevronRight v-if="i > 0" class="size-3.5 text-muted-foreground" aria-hidden="true" />
                <span
                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1"
                    :class="s.key === current ? 'border-primary bg-primary text-primary-foreground' : s.docs.length ? 'bg-card' : 'border-dashed text-muted-foreground'"
                    :aria-current="s.key === current ? 'step' : undefined" :data-testid="`trail-${s.key}`"
                >
                    <span class="font-medium">{{ s.label }}</span>
                    <template v-if="s.docs.length">
                        <template v-for="d in s.docs" :key="d.href">
                            <span v-if="s.key === current && s.docs.length === 1" class="font-mono opacity-90">{{ d.number }}</span>
                            <Link v-else :href="d.href" class="font-mono underline underline-offset-2" :class="s.key === current ? '' : 'text-foreground'">{{ d.number }}</Link>
                        </template>
                    </template>
                    <span v-else class="italic">not yet</span>
                </span>
            </li>
        </ol>
    </nav>
</template>
