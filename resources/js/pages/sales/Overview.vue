<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CheckCircle2, ClipboardList, FileQuestion, ShoppingBag } from '@lucide/vue';
import BarList from '@/components/foundation/BarList.vue';
import FlowSteps from '@/components/foundation/FlowSteps.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import { formatMoney } from '@/lib/format';

const props = defineProps<{
    kpis: { open_orders: number; open_value: string; quotations: number; to_approve: number; delivered_value: string };
    pipeline: { label: string; count: number; href: string; hot?: boolean }[];
    topCustomers: { name: string | null; value: string }[];
}>();
const max = Math.max(1, ...props.topCustomers.map((c) => Number(c.value)));
</script>

<template>
    <Head title="Sales" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Sales" description="Quotation to delivery. Approving an order sets its stock aside; Logistics or the order itself hands it over." />
        <KpiRow>
            <KpiCard testid="kpi-open" :value="String(kpis.open_orders)" label="Open sales orders" :note="`${formatMoney(Number(kpis.open_value))} still to deliver`" :icon="ShoppingBag" tone="pink" />
            <KpiCard :value="String(kpis.quotations)" label="Quotations out" :icon="FileQuestion" />
            <KpiCard :value="String(kpis.to_approve)" label="Orders to approve" :warn="kpis.to_approve > 0" :icon="ClipboardList" tone="pink" />
            <KpiCard :value="formatMoney(Number(kpis.delivered_value))" label="Delivered this year" note="Invoicing comes with Receivables" :icon="CheckCircle2" />
        </KpiRow>
        <SectionCard title="Order-to-cash pipeline"><FlowSteps :steps="pipeline" /></SectionCard>
        <SectionCard title="Top customers" subtitle="Approved orders this year">
            <BarList v-if="topCustomers.length" :rows="topCustomers.map((c) => ({ label: c.name ?? '', value: Number(c.value), text: formatMoney(Number(c.value)) }))" :max="max" />
            <p v-else class="text-sm text-muted-foreground">No approved orders yet.</p>
        </SectionCard>
    </div>
</template>
