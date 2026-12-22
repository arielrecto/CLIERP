<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import BarList from '@/components/foundation/BarList.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';

const props = defineProps<{
    scores: { vendor: string; receipts: number; on_time: number | null; quality: number | null }[];
    priceChanges: { vendor: string; change: number }[];
    windowDays: number;
}>();
const onTime = props.scores.filter((s) => s.on_time !== null).map((s) => ({ label: s.vendor, value: s.on_time as number, text: `${s.on_time}%` }));
const quality = props.scores.filter((s) => s.quality !== null).map((s) => ({ label: s.vendor, value: s.quality as number, text: `${s.quality}%` }));
const prices = props.priceChanges.map((p) => ({ label: p.vendor, value: Math.abs(p.change), text: `${p.change > 0 ? '+' : ''}${p.change}%` }));
</script>

<template>
    <Head title="Vendor performance" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Vendor performance" :description="`Scored from real receipts in the last ${windowDays} days: delivered by the expected date, accepted after inspection, and how our price per unit has moved.`" />
        <div class="grid gap-4 lg:grid-cols-3">
            <SectionCard title="On-time delivery" subtitle="Receipts by the expected date"><BarList v-if="onTime.length" :rows="onTime" /><p v-else class="text-sm text-muted-foreground">No receipts with an expected date yet.</p></SectionCard>
            <SectionCard title="Accepted quality" subtitle="Accepted ÷ received"><BarList v-if="quality.length" :rows="quality" tone="pink" /><p v-else class="text-sm text-muted-foreground">No receipts yet.</p></SectionCard>
            <SectionCard title="Price change" subtitle="Latest vs first price, per item"><BarList v-if="prices.length" :rows="prices" :max="10" /><p v-else class="text-sm text-muted-foreground">Needs two orders of the same item.</p></SectionCard>
        </div>
    </div>
</template>
