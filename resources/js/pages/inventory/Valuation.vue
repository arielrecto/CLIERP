<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import BarList from '@/components/foundation/BarList.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import { formatMoney } from '@/lib/format';

defineProps<{
    total: string; method: string;
    byWarehouse: { name: string | null; items: number; value: string }[];
    items: { sku: string | null; name: string | null; unit: string | null; warehouse: string | null; quantity: string; average_cost: string; value: string; share: number }[];
}>();
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
</script>

<template>
    <Head title="Stock valuation" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Stock valuation" description="What the stock on hand is worth at cost. With Accounting on, this total equals the Merchandise Inventory account, and the Trial balance page shows any difference.">
            <span class="rounded-2xl border bg-card px-4 py-2 text-sm">Total <b class="ml-1 text-lg tabular-nums" data-testid="valuation-total">{{ formatMoney(Number(total)) }}</b></span>
        </PageHeader>
        <div class="grid gap-4 lg:grid-cols-3">
            <SectionCard title="By warehouse" subtitle="Value at cost"><BarList v-if="byWarehouse.length" :rows="byWarehouse.map((w) => ({ label: w.name ?? '', value: Number(w.value), text: formatMoney(Number(w.value)) }))" :max="Math.max(...byWarehouse.map((w) => Number(w.value)))" /><p v-else class="text-sm text-muted-foreground">No stock yet.</p></SectionCard>
            <SectionCard title="Costing method" class="lg:col-span-2"><p class="text-sm">{{ method }}. Each receipt blends into the running average cost; every removal leaves at that average, so what is left is always valued at the blended cost. FIFO is not offered yet.</p></SectionCard>
        </div>
        <SectionCard title="Stock by item" subtitle="Largest first">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Item</th><th class="p-2 font-medium">Warehouse</th><th class="p-2 text-right font-medium">On hand</th><th class="p-2 text-right font-medium">Average cost</th><th class="p-2 text-right font-medium">Value</th><th class="p-2 text-right font-medium">Share</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, k) in items" :key="k" class="border-b last:border-0"><td class="p-2"><b>{{ i.name }}</b><span class="block font-mono text-xs text-muted-foreground">{{ i.sku }}</span></td><td class="p-2">{{ i.warehouse }}</td><td class="p-2 text-right tabular-nums">{{ qty(i.quantity) }} {{ i.unit }}</td><td class="p-2 text-right tabular-nums">{{ formatMoney(Number(i.average_cost)) }}</td><td class="p-2 text-right tabular-nums">{{ formatMoney(Number(i.value)) }}</td><td class="p-2 text-right tabular-nums">{{ i.share }}%</td></tr>
                        <tr v-if="!items.length"><td colspan="6" class="p-6 text-center text-muted-foreground">No stock on hand.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>
    </div>
</template>
