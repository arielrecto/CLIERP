<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';

type Buckets = { current: string; d1_30: string; d31_60: string; d61_90: string; over_90: string };
const props = defineProps<{ as_of: string; report: { totals: Buckets; rows: { vendor_id: number; vendor: string; buckets: Buckets; total: string }[] } }>();
const asOf = ref(props.as_of);
const cols: { key: keyof Buckets; title: string }[] = [{ key: 'current', title: 'Not yet due' }, { key: 'd1_30', title: '1–30 days' }, { key: 'd31_60', title: '31–60 days' }, { key: 'd61_90', title: '61–90 days' }, { key: 'over_90', title: 'Over 90 days' }];
const money = (v: string) => (Number(v) === 0 ? '–' : formatMoney(Number(v)));
const grand = () => Object.values(props.report.totals).reduce((a, b) => a + Number(b), 0);
</script>

<template>
    <Head title="Payables aging" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Payables aging" description="What we owe vendors, by how late it is past the due date." />
        <label class="flex items-center gap-2 text-sm">As of <Input v-model="asOf" type="date" class="w-44" aria-label="As of" @change="router.get('/purchasing/aging', { as_of: asOf }, { preserveState: true, replace: true })" /></label>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-muted-foreground"><tr><th class="p-3 text-left">Vendor</th><th v-for="c in cols" :key="c.key" class="p-3 text-right">{{ c.title }}</th><th class="p-3 text-right">Total</th></tr></thead>
                <tbody>
                    <tr v-for="r in report.rows" :key="r.vendor_id" class="border-t" :data-testid="`aging-${r.vendor}`">
                        <td class="p-3 font-medium">{{ r.vendor }}</td><td v-for="c in cols" :key="c.key" class="p-3 text-right tabular-nums">{{ money(r.buckets[c.key]) }}</td><td class="p-3 text-right font-semibold tabular-nums">{{ formatMoney(Number(r.total)) }}</td>
                    </tr>
                    <tr v-if="!report.rows.length"><td :colspan="7" class="p-6 text-center text-muted-foreground">We owe nobody anything.</td></tr>
                </tbody>
                <tfoot v-if="report.rows.length"><tr class="border-t font-semibold"><td class="p-3">Total</td><td v-for="c in cols" :key="c.key" class="p-3 text-right tabular-nums">{{ money(report.totals[c.key]) }}</td><td class="p-3 text-right tabular-nums" data-testid="aging-total">{{ formatMoney(grand()) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
</template>
