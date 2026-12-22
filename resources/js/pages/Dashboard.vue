<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/foundation/PageHeader.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { iconFor } from '@/lib/icons';
import { dashboard } from '@/routes';

defineOptions({ layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] } });
defineProps<{
    today: string;
    kpis: { label: string; value: string; note?: string; icon: string; warn?: boolean }[];
    attention: { title: string; detail: string; status: string; href?: string }[];
}>();
</script>

<template>
    <Head title="Dashboard" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Dashboard" :description="today" />

        <KpiRow v-if="kpis.length">
            <KpiCard v-for="(k, i) in kpis" :key="k.label" :label="k.label" :value="k.value" :note="k.note" :warn="k.warn" :icon="iconFor(k.icon)" :tone="i % 2 ? 'sage' : 'pink'" />
        </KpiRow>
        <p v-else class="rounded-2xl border bg-card p-5 text-sm text-muted-foreground">Nothing to show yet. Switch on a module under Setup, then its figures appear here.</p>

        <SectionCard title="Needs attention" subtitle="Items waiting on someone">
            <ul v-if="attention.length" class="grid gap-2.5" data-testid="attention">
                <li v-for="a in attention" :key="a.title" class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/50 px-3.5 py-3">
                    <div class="min-w-0">
                        <component :is="a.href ? Link : 'span'" :href="a.href" class="font-medium">{{ a.title }}</component>
                        <small class="block text-muted-foreground">{{ a.detail }}</small>
                    </div>
                    <StatusPill :status="a.status" />
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">Nothing is waiting on you.</p>
        </SectionCard>
    </div>
</template>
