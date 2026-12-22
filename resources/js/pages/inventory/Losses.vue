<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays, TrendingDown } from '@lucide/vue';
import BarList from '@/components/foundation/BarList.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import { formatMoney, label } from '@/lib/format';

const props = defineProps<{
    year: number; total: string; thisMonth: string; lastMonth: string; months: number[];
    causes: { reason: string; value: number }[];
    register: { date: string; reference: string; name: string | null; warehouse: string | null; reason: string | null; quantity: string; unit: string | null; value: string; note: string | null }[];
}>();
const names = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const maxMonth = Math.max(1, ...props.months);
const change = Number(props.lastMonth) > 0 ? Math.round(((Number(props.thisMonth) - Number(props.lastMonth)) / Number(props.lastMonth)) * 100) : null;
</script>

<template>
    <Head title="Stock losses" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Losses" description="Stock written off by a negative adjustment or a count shortage, valued at cost. With Accounting on, each one is posted to Inventory Loss (51200) when it is recorded." />
        <KpiRow>
            <KpiCard :value="formatMoney(Number(total))" :label="`Losses, ${year}`" note="Inventory Loss, 51200" :icon="TrendingDown" tone="pink" />
            <KpiCard :value="formatMoney(Number(thisMonth))" label="This month" :note="change === null ? undefined : `${Math.abs(change)}% ${change > 0 ? 'more' : 'less'} than last month`" :warn="change !== null && change > 0" :icon="CalendarDays" />
        </KpiRow>
        <div class="grid gap-4 lg:grid-cols-2">
            <SectionCard title="Losses by month" :subtitle="String(year)"><BarList :rows="months.map((v, i) => ({ label: names[i], value: v, text: formatMoney(v) }))" :max="maxMonth" tone="pink" /></SectionCard>
            <SectionCard title="By cause" subtitle="Year to date"><BarList v-if="causes.length" :rows="causes.map((c) => ({ label: label(c.reason), value: c.value, text: formatMoney(c.value) }))" :max="causes[0].value" /><p v-else class="text-sm text-muted-foreground">No losses recorded this year.</p></SectionCard>
        </div>
        <SectionCard title="Loss register" subtitle="Latest 30">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Date</th><th class="p-2 font-medium">Reference</th><th class="p-2 font-medium">Item</th><th class="p-2 font-medium">Warehouse</th><th class="p-2 font-medium">Cause</th><th class="p-2 text-right font-medium">Quantity</th><th class="p-2 text-right font-medium">Value at cost</th></tr></thead>
                    <tbody>
                        <tr v-for="(r, i) in register" :key="i" class="border-b last:border-0"><td class="p-2">{{ r.date }}</td><td class="p-2 font-mono">{{ r.reference }}</td><td class="p-2">{{ r.name }}</td><td class="p-2">{{ r.warehouse }}</td><td class="p-2">{{ r.reason ? label(r.reason) : '—' }}<span v-if="r.note" class="block text-xs text-muted-foreground">{{ r.note }}</span></td><td class="p-2 text-right tabular-nums">{{ Number(r.quantity) }} {{ r.unit }}</td><td class="p-2 text-right tabular-nums">{{ formatMoney(Number(r.value)) }}</td></tr>
                        <tr v-if="!register.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No losses recorded.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>
    </div>
</template>
