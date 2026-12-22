<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { formatDateTime } from '@/lib/format';
import type { ActivityRow, Paginated } from '@/types';

const props = defineProps<{ q: string; logs: Paginated<ActivityRow> }>();
const search = ref(props.q);
const run = () => router.get('/foundation/activity', { q: search.value || undefined }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Activity log" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Activity log" description="A permanent record of sign-ins and changes. Entries cannot be edited or deleted.">
            <form class="flex gap-2" role="search" @submit.prevent="run">
                <input v-model="search" type="search" aria-label="Search activity" placeholder="Search…" class="h-9 w-56 rounded-md border bg-card px-3 text-sm">
            </form>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">When</th><th class="p-3 font-medium">Who</th><th class="p-3 font-medium">What</th><th class="p-3 font-medium">Event</th></tr></thead>
                <tbody>
                    <tr v-for="l in logs.data" :key="l.id" class="border-b last:border-0" data-testid="log-row">
                        <td class="p-3 whitespace-nowrap">{{ formatDateTime(l.at) }}</td>
                        <td class="p-3">{{ l.user ?? 'System' }}</td>
                        <td class="p-3">{{ l.description }}</td>
                        <td class="p-3 font-mono text-xs text-muted-foreground">{{ l.event }}</td>
                    </tr>
                    <tr v-if="!logs.data.length"><td colspan="4" class="p-8 text-center text-muted-foreground">Nothing recorded yet.</td></tr>
                </tbody>
            </table>
        </div>

        <nav v-if="logs.last_page > 1" class="flex flex-wrap gap-1" aria-label="Pagination">
            <template v-for="(l, i) in logs.links" :key="i">
                <Link v-if="l.url" :href="l.url" preserve-state class="rounded-md border px-3 py-1 text-sm" :class="l.active ? 'bg-primary text-primary-foreground' : 'bg-card'" v-html="l.label" />
                <span v-else class="rounded-md border px-3 py-1 text-sm opacity-50" v-html="l.label" />
            </template>
        </nav>
    </div>
</template>
