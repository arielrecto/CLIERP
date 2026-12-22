<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';

type Trip = { id: number; number: string; customer: string; time: string | null; status: string; weight: string | null };
defineProps<{
    week: string; previous: string; next: string;
    board: { days: { date: string; label: string }[]; rows: { vehicle: { id: number | null; plate: string; description: string; capacity: string | null; status: string }; cells: Trip[][] }[] };
}>();
const load = (cells: Trip[]) => cells.reduce((t, c) => t + Number(c.weight ?? 0), 0);
</script>

<template>
    <Head title="Schedule" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Schedule" description="One week of trips by vehicle. Give a delivery a vehicle, date and time from the Deliveries tab.">
            <Button as-child variant="outline" size="icon" aria-label="Previous week"><Link :href="`/logistics/schedule?week=${previous}`"><ChevronLeft /></Link></Button>
            <Button as-child variant="outline" size="icon" aria-label="Next week"><Link :href="`/logistics/schedule?week=${next}`"><ChevronRight /></Link></Button>
        </PageHeader>
        <SectionCard :title="`Week of ${board.days[0].label}`" subtitle="Monday to Saturday">
            <div class="overflow-x-auto" data-testid="schedule">
                <div class="grid min-w-[900px] gap-px rounded-xl bg-border" :style="{ gridTemplateColumns: `11rem repeat(${board.days.length}, minmax(0, 1fr))` }">
                    <div class="bg-card p-2" />
                    <div v-for="d in board.days" :key="d.date" class="bg-card p-2 text-sm font-medium">{{ d.label }}</div>
                    <template v-for="r in board.rows" :key="r.vehicle.plate">
                        <div class="bg-card p-2"><b class="block text-sm">{{ r.vehicle.plate }}</b><span class="block text-xs text-muted-foreground">{{ r.vehicle.description }}</span><StatusPill v-if="r.vehicle.id !== null" :status="r.vehicle.status" class="mt-1" /></div>
                        <div v-for="(cell, i) in r.cells" :key="i" class="grid content-start gap-1 bg-card p-1.5">
                            <div v-for="t in cell" :key="t.id" class="rounded-lg bg-primary/15 p-1.5 text-xs" :class="t.status === 'failed' ? 'bg-destructive/15' : t.status === 'delivered' ? 'bg-muted' : ''" :data-testid="`trip-${t.number}`">
                                <b class="block">{{ t.number }}</b><span class="block truncate">{{ t.customer }}</span><span class="text-muted-foreground">{{ t.time ?? '' }}{{ t.weight ? ` · ${Number(t.weight).toLocaleString('en-PH')} kg` : '' }}</span>
                            </div>
                            <span v-if="r.vehicle.capacity && load(cell) > Number(r.vehicle.capacity)" class="text-xs font-medium text-destructive">Over capacity</span>
                        </div>
                    </template>
                </div>
            </div>
        </SectionCard>
    </div>
</template>
