<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import type { PeriodRow } from '@/types';

const props = defineProps<{ year: number; years: number[]; periods: PeriodRow[] }>();
const { can } = usePermissions();
const generate = useForm({ year: props.year + (props.years.includes(props.year) ? 1 : 0) });

const monthName = (n: number) => new Date(2000, n - 1, 1).toLocaleString('en', { month: 'long' });
const go = (year: number) => router.get('/foundation/periods', { year }, { preserveState: true });
const set = (p: PeriodRow, status: string) => router.put(`/foundation/periods/${p.id}`, { status }, { preserveScroll: true });

const actions = (p: PeriodRow) =>
    ({ open: [['Close', 'closed']], closed: [['Reopen', 'open'], ['Lock', 'locked']], locked: [] })[p.status] as [string, string][];
</script>

<template>
    <Head title="Fiscal periods" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Fiscal periods" description="Open accepts postings. Closed accepts entries only from the chief accountant. Locked is final: fix it with a reversing entry in an open period.">
            <select v-if="years.length" aria-label="Fiscal year" class="h-9 rounded-md border bg-card px-3 text-sm" :value="year" @change="go(Number(($event.target as HTMLSelectElement).value))">
                <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
            </select>
            <form v-if="can('foundation.periods.configure')" class="flex items-center gap-2" @submit.prevent="generate.post('/foundation/periods')">
                <input v-model.number="generate.year" type="number" min="2000" max="2100" aria-label="Year to generate" class="h-9 w-24 rounded-md border bg-card px-3 text-sm">
                <Button type="submit" variant="outline" :disabled="generate.processing" data-testid="generate-year"><Plus /> Generate year</Button>
            </form>
        </PageHeader>

        <p v-if="!periods.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">No periods for {{ year }}. Generate the year to start.</p>

        <div v-else class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[560px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Period</th><th class="p-3 font-medium">From</th><th class="p-3 font-medium">To</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="p in periods" :key="p.id" class="border-b last:border-0" :data-testid="`period-${p.number}`">
                        <td class="p-3 font-medium">{{ p.number }} · {{ monthName(p.number) }}</td>
                        <td class="p-3">{{ p.starts_on }}</td><td class="p-3">{{ p.ends_on }}</td>
                        <td class="p-3"><StatusPill :status="p.status" /></td>
                        <td class="flex justify-end gap-2 p-3">
                            <template v-if="can('foundation.periods.configure')">
                                <Button v-for="[text, to] in actions(p)" :key="to" variant="outline" size="sm" :data-testid="`period-${p.number}-${to}`" @click="set(p, to)">{{ text }}</Button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
