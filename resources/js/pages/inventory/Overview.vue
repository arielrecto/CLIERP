<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowLeftRight, Boxes, PackageCheck, Truck, TrendingDown, Warehouse } from '@lucide/vue';
import BarList from '@/components/foundation/BarList.vue';
import FlowSteps from '@/components/foundation/FlowSteps.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { formatMoney, label } from '@/lib/format';

type Row = { sku: string | null; name: string | null; unit: string | null; quantity: string; reference: string; party: string | null; href: string };
const props = defineProps<{
    incoming: { orders: number; lines: number; overdue: number; items: (Row & { expected: string | null })[] };
    outgoing: { deliveries: number; lines: number; items: (Row & { scheduled: string | null; status: string; warehouse: string | null })[] };
    kpis: { value: string; items: number; warehouses: number; movements: number; losses: string };
    flow: { receipts: number; issues: number; transfers: number; adjustments: number; reorder: number; counts_open: number };
    byWarehouse: { name: string | null; value: string; items: number }[];
    recent: { date: string; type: string; name: string | null; warehouse: string | null; quantity: string; reference: string }[];
}>();
const steps = [
    { count: props.flow.receipts, label: 'Receipts this month', href: '/inventory/movements?type=receipt' },
    { count: props.flow.issues, label: 'Issues this month', href: '/inventory/movements?type=issue' },
    { count: props.flow.transfers, label: 'Transfers this month', href: '/inventory/movements?type=transfer_out' },
    { count: props.flow.adjustments, label: 'Adjustments this month', href: '/inventory/movements?type=adjustment' },
    { count: props.flow.reorder, label: 'Items to reorder', href: '/inventory/replenishment', hot: props.flow.reorder > 0 },
    { count: props.flow.counts_open, label: 'Counts in progress', href: '/inventory/counts', hot: props.flow.counts_open > 0 },
];
const max = Math.max(1, ...props.byWarehouse.map((w) => Number(w.value)));
const plain = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4, signDisplay: 'exceptZero' });
</script>

<template>
    <Head title="Inventory" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Inventory" description="Warehouses, stock and valuation. Every figure is read from the stock ledger, which is never edited in place." />
        <KpiRow>
            <KpiCard :value="formatMoney(Number(kpis.value))" label="Inventory value" note="Weighted-average cost" :icon="Boxes" tone="pink" />
            <KpiCard :value="String(kpis.items)" label="Items on hand" :icon="Warehouse" />
            <KpiCard :value="String(kpis.movements)" label="Movements this month" :icon="ArrowLeftRight" tone="pink" />
            <KpiCard :value="formatMoney(Number(kpis.losses))" label="Losses this month" :warn="Number(kpis.losses) > 0" :note="Number(kpis.losses) > 0 ? 'Written off from stock' : undefined" :icon="TrendingDown" />
        </KpiRow>
        <div class="grid gap-4 lg:grid-cols-2">
            <SectionCard title="Incoming" href="/inventory/incoming" :subtitle="`${incoming.orders} open order${incoming.orders === 1 ? '' : 's'}${incoming.overdue ? `, ${incoming.overdue} late` : ''}`">
                <ul v-if="incoming.items.length" class="grid gap-2 text-sm" data-testid="incoming-list">
                    <li v-for="(i, k) in incoming.items" :key="k" class="flex items-center justify-between gap-3 rounded-xl bg-muted/50 px-3 py-2">
                        <span class="min-w-0"><b class="block truncate">{{ i.name }}</b><span class="text-xs text-muted-foreground">{{ i.reference }} · {{ i.party }} · {{ i.expected ? `due ${i.expected}` : 'no date' }}</span></span>
                        <span class="flex items-center gap-1.5 whitespace-nowrap tabular-nums text-primary"><PackageCheck class="size-4" />{{ plain(i.quantity) }} {{ i.unit }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">Nothing is on order. Approved purchase orders that have not arrived show up here.</p>
            </SectionCard>
            <SectionCard title="Outgoing" href="/inventory/outgoing" :subtitle="`${outgoing.deliveries} document${outgoing.deliveries === 1 ? '' : 's'} holding stock`">
                <ul v-if="outgoing.items.length" class="grid gap-2 text-sm" data-testid="outgoing-list">
                    <li v-for="(o, k) in outgoing.items" :key="k" class="flex items-center justify-between gap-3 rounded-xl bg-muted/50 px-3 py-2">
                        <span class="min-w-0"><b class="block truncate">{{ o.name }}</b><span class="text-xs text-muted-foreground">{{ o.reference }} · {{ o.party }} · {{ o.warehouse }} · {{ o.scheduled }}</span></span>
                        <span class="flex items-center gap-2 whitespace-nowrap tabular-nums"><StatusPill :status="o.status" /><Truck class="size-4 text-amber-700 dark:text-amber-300" />{{ plain(o.quantity) }} {{ o.unit }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">No stock is reserved. Approved sales orders and deliveries that are ready, loading or on the road set stock aside here.</p>
            </SectionCard>
        </div>
        <SectionCard title="Flow of goods" subtitle="This month"><FlowSteps :steps="steps" /></SectionCard>
        <div class="grid gap-4 lg:grid-cols-2">
            <SectionCard title="Value by warehouse"><BarList v-if="byWarehouse.length" :rows="byWarehouse.map((w) => ({ label: w.name ?? '', value: Number(w.value), text: formatMoney(Number(w.value)) }))" :max="max" /><p v-else class="text-sm text-muted-foreground">No stock yet. Enter opening stock on the Stock tab.</p></SectionCard>
            <SectionCard title="Latest movements">
                <ul v-if="recent.length" class="grid gap-2 text-sm">
                    <li v-for="(m, i) in recent" :key="i" class="flex items-center justify-between gap-3 rounded-xl bg-muted/50 px-3 py-2"><span class="min-w-0 truncate"><b>{{ m.name }}</b> <span class="text-muted-foreground">{{ label(m.type) }} · {{ m.warehouse }} · {{ m.reference }}</span></span><span class="tabular-nums">{{ qty(m.quantity) }}</span></li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">No movements yet.</p>
            </SectionCard>
        </div>
    </div>
</template>
