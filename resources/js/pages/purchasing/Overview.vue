<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Banknote, ShoppingCart } from '@lucide/vue';
import FlowSteps from '@/components/foundation/FlowSteps.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { formatMoney } from '@/lib/format';

const props = defineProps<{
    flow: { requisitions: number; forApproval: number; toReceive: number; receipts: number; held: number };
    openValue: string;
    spendThisMonth: string;
    recent: { number: string; vendor: string | null; date: string; total: string; status: string }[];
}>();
const steps = [
    { count: props.flow.requisitions, label: 'Requisitions pending', href: '/purchasing/requisitions' },
    { count: props.flow.forApproval, label: 'Orders for approval', href: '/purchasing/orders?status=for_approval', hot: props.flow.forApproval > 0 },
    { count: props.flow.toReceive, label: 'Orders to receive', href: '/purchasing/orders' },
    { count: props.flow.receipts, label: 'Receipts this month', href: '/purchasing/receipts' },
    { count: props.flow.held, label: 'Invoices on hold', href: '/purchasing/invoices', hot: props.flow.held > 0 },
];
</script>

<template>
    <Head title="Purchasing" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchasing" description="Procure to pay: request, order, receive, then match the vendor's bill." />
        <KpiRow>
            <KpiCard :value="formatMoney(Number(openValue))" label="Open orders, still to receive" :icon="ShoppingCart" tone="pink" />
            <KpiCard :value="formatMoney(Number(spendThisMonth))" label="Invoiced this month" :icon="Banknote" />
        </KpiRow>
        <SectionCard title="Pipeline" subtitle="Where documents are right now"><FlowSteps :steps="steps" /></SectionCard>
        <SectionCard title="Recent purchase orders">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Number</th><th class="p-2 font-medium">Vendor</th><th class="p-2 font-medium">Date</th><th class="p-2 text-right font-medium">Total</th><th class="p-2 font-medium">Status</th></tr></thead>
                    <tbody>
                        <tr v-for="o in recent" :key="o.number" class="border-b last:border-0"><td class="p-2 font-mono">{{ o.number }}</td><td class="p-2">{{ o.vendor }}</td><td class="p-2">{{ o.date }}</td><td class="p-2 text-right tabular-nums">{{ formatMoney(Number(o.total)) }}</td><td class="p-2"><StatusPill :status="o.status" /></td></tr>
                        <tr v-if="!recent.length"><td colspan="5" class="p-4 text-center text-muted-foreground">No purchase orders yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>
    </div>
</template>
