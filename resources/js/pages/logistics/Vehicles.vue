<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';

type Vehicle = { id: number; plate: string; description: string; type: string | null; capacity: string | null; driver: string | null; status: string; odometer: number; next_service: string | null; service_note: string | null; active: boolean };
const props = defineProps<{ vehicles: Vehicle[]; statuses: string[]; today: string }>();
const { can } = usePermissions();
const due = (v: Vehicle) => v.next_service !== null && v.next_service <= props.today;
</script>

<template>
    <Head title="Vehicles" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Vehicles" description="The fleet: capacity, driver, odometer and when each vehicle is due for service. A vehicle in maintenance cannot be sent out.">
            <Button v-if="can('logistics.vehicles.manage')" as-child><Link href="/logistics/vehicles/create" data-testid="add-vehicle"><Plus /> Add vehicle</Link></Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Plate</th><th class="p-3 font-medium">Vehicle</th><th class="p-3 text-right font-medium">Capacity</th><th class="p-3 font-medium">Driver</th><th class="p-3 text-right font-medium">Odometer</th><th class="p-3 font-medium">Next service</th><th class="p-3 font-medium">Status</th></tr></thead>
                <tbody>
                    <tr v-for="v in vehicles" :key="v.id" class="border-b last:border-0" :class="v.active ? '' : 'opacity-50'" :data-testid="`vehicle-${v.plate}`">
                        <td class="p-3 font-semibold"><Link :href="`/logistics/vehicles/${v.id}`" class="hover:underline" data-testid="vehicle-link">{{ v.plate }}</Link></td>
                        <td class="p-3">{{ v.description }}<span v-if="v.type" class="block text-xs text-muted-foreground">{{ label(v.type) }}</span></td>
                        <td class="p-3 text-right tabular-nums">{{ v.capacity ? `${Number(v.capacity).toLocaleString('en-PH')} kg` : '' }}</td>
                        <td class="p-3">{{ v.driver }}</td>
                        <td class="p-3 text-right tabular-nums">{{ v.odometer.toLocaleString('en-PH') }} km</td>
                        <td class="p-3"><span :class="due(v) ? 'font-medium text-destructive' : ''">{{ v.next_service ?? '' }}</span><span v-if="v.service_note" class="block text-xs text-muted-foreground">{{ v.service_note }}</span></td>
                        <td class="p-3"><StatusPill :status="v.status" /></td>
                    </tr>
                    <tr v-if="!vehicles.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No vehicles yet.</td></tr>
                </tbody>
            </table>
        </div>

    </div>
</template>
