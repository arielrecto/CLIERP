<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/** A titled card. With href, the title opens the full list behind it and a "View all" link sits beside it. */
defineProps<{ title: string; subtitle?: string; href?: string }>();
</script>

<template>
    <section class="rounded-2xl border bg-card p-5">
        <header class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-heading text-lg font-semibold"><Link v-if="href" :href="href" class="hover:underline">{{ title }}</Link><template v-else>{{ title }}</template></h2>
            <span class="flex items-baseline gap-3">
                <span v-if="subtitle" class="text-sm text-muted-foreground">{{ subtitle }}</span>
                <Link v-if="href" :href="href" class="text-sm font-medium text-primary hover:underline" :data-testid="`view-all-${title.toLowerCase()}`">View all</Link>
            </span>
        </header>
        <slot />
    </section>
</template>
