<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CheckCircle2, PackageCheck, Truck, TriangleAlert } from '@lucide/vue';
import FlowSteps from '@/components/foundation/FlowSteps.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { label } from '@/lib/format';

const props = defineProps<{
    kpis: { today: number; in_transit: number; to_load: number; delivered: number; failed: number };
    pipeline: { status: string; count: number }[];
    onRoad: { number: string; customer: string; address: string; vehicle: string | null; driver: string | null; status: string }[];
    fleet: { plate: string; description: string; status: string; driver: string | null }[];
}>();
const steps = props.pipeline.map((p) => ({ count: p.count, label: label(p.status), href: `/logistics/deliveries?status=${p.status}`, hot: p.status === 'failed' && p.count > 0 }));
</script>

<template>
    <Head title="Logistics" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Logistics" description="Deliveries, vehicles and the dispatch schedule. Stock is set aside when a delivery is ready and leaves the warehouse when the customer has it." />
        <KpiRow>
            <KpiCard testid="kpi-today" :value="String(kpis.today)" label="Deliveries today" :icon="Truck" tone="pink" />
            <KpiCard testid="kpi-transit" :value="String(kpis.in_transit)" label="On the road" :icon="Truck" />
            <KpiCard testid="kpi-load" :value="String(kpis.to_load)" label="Ready to load" :icon="PackageCheck" tone="pink" />
            <KpiCard testid="kpi-delivered" :value="String(kpis.delivered)" label="Delivered this month" :icon="CheckCircle2" />
            <KpiCard :value="String(kpis.failed)" label="Failed, to reschedule" :warn="kpis.failed > 0" :icon="TriangleAlert" />
        </KpiRow>
        <SectionCard title="Delivery pipeline"><FlowSteps :steps="steps" /></SectionCard>
        <div class="grid gap-4 lg:grid-cols-2">
            <SectionCard title="Trips on the road">
                <ul v-if="onRoad.length" class="grid gap-2 text-sm">
                    <li v-for="d in onRoad" :key="d.number" class="flex items-center justify-between gap-3 rounded-xl bg-muted/50 px-3 py-2"><span class="min-w-0"><b>{{ d.number }} · {{ d.customer }}</b><span class="block truncate text-xs text-muted-foreground">{{ d.vehicle }} {{ d.driver ? `· ${d.driver}` : '' }} · {{ d.address }}</span></span><StatusPill :status="d.status" /></li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">Nothing is loading or on the road.</p>
            </SectionCard>
            <SectionCard title="Fleet status">
                <ul v-if="fleet.length" class="grid gap-2 text-sm">
                    <li v-for="v in fleet" :key="v.plate" class="flex items-center justify-between gap-3 rounded-xl bg-muted/50 px-3 py-2"><span><b>{{ v.plate }}</b><span class="block text-xs text-muted-foreground">{{ v.description }}{{ v.driver ? ` · ${v.driver}` : '' }}</span></span><StatusPill :status="v.status" /></li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">No vehicles yet. <Link href="/logistics/vehicles" class="underline">Add one</Link>.</p>
            </SectionCard>
        </div>
    </div>
</template>
