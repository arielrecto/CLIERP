<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';

type Vehicle = { id: number; plate: string; description: string; type: string | null; capacity: string | null; driver: string | null; status: string; odometer: number; next_service: string | null; service_note: string | null; active: boolean };
const props = defineProps<{ vehicles: Vehicle[]; statuses: string[]; today: string }>();
const { can } = usePermissions();
const open = ref(false);
const editing = ref<Vehicle | null>(null);
const form = useForm({ plate: '', description: '', vehicle_type: '', capacity_kg: '', driver: '', odometer_km: '0', next_service_date: '', service_note: '', status: 'available', is_active: true });
function start(v: Vehicle | null) {
    editing.value = v;
    form.clearErrors();
    form.plate = v?.plate ?? '';
    form.description = v?.description ?? '';
    form.vehicle_type = v?.type ?? '';
    form.capacity_kg = v?.capacity ? String(Number(v.capacity)) : '';
    form.driver = v?.driver ?? '';
    form.odometer_km = String(v?.odometer ?? 0);
    form.next_service_date = v?.next_service ?? '';
    form.service_note = v?.service_note ?? '';
    form.status = v?.status ?? 'available';
    form.is_active = v?.active ?? true;
    open.value = true;
}
function save() {
    const t = form.transform((d) => ({ ...d, vehicle_type: d.vehicle_type || null, capacity_kg: d.capacity_kg || null, driver: d.driver || null, next_service_date: d.next_service_date || null, service_note: d.service_note || null }));
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) t.put(`/logistics/vehicles/${editing.value.id}`, done);
    else t.post('/logistics/vehicles', done);
}
const due = (v: Vehicle) => v.next_service !== null && v.next_service <= props.today;
</script>

<template>
    <Head title="Vehicles" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Vehicles" description="The fleet: capacity, driver, odometer and when each vehicle is due for service. A vehicle in maintenance cannot be sent out.">
            <Button v-if="can('logistics.vehicles.manage')" data-testid="add-vehicle" @click="start(null)"><Plus /> Add vehicle</Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Plate</th><th class="p-3 font-medium">Vehicle</th><th class="p-3 text-right font-medium">Capacity</th><th class="p-3 font-medium">Driver</th><th class="p-3 text-right font-medium">Odometer</th><th class="p-3 font-medium">Next service</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="v in vehicles" :key="v.id" class="border-b last:border-0" :class="v.active ? '' : 'opacity-50'" :data-testid="`vehicle-${v.plate}`">
                        <td class="p-3 font-semibold">{{ v.plate }}</td>
                        <td class="p-3">{{ v.description }}<span v-if="v.type" class="block text-xs text-muted-foreground">{{ label(v.type) }}</span></td>
                        <td class="p-3 text-right tabular-nums">{{ v.capacity ? `${Number(v.capacity).toLocaleString('en-PH')} kg` : '' }}</td>
                        <td class="p-3">{{ v.driver }}</td>
                        <td class="p-3 text-right tabular-nums">{{ v.odometer.toLocaleString('en-PH') }} km</td>
                        <td class="p-3"><span :class="due(v) ? 'font-medium text-destructive' : ''">{{ v.next_service ?? '' }}</span><span v-if="v.service_note" class="block text-xs text-muted-foreground">{{ v.service_note }}</span></td>
                        <td class="p-3"><StatusPill :status="v.status" /></td>
                        <td class="p-3 text-right"><Button v-if="can('logistics.vehicles.manage')" size="sm" variant="ghost" @click="start(v)">Edit</Button></td>
                    </tr>
                    <tr v-if="!vehicles.length"><td colspan="8" class="p-6 text-center text-muted-foreground">No vehicles yet.</td></tr>
                </tbody>
            </table>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader><DialogTitle>{{ editing ? 'Edit vehicle' : 'Add vehicle' }}</DialogTitle><DialogDescription>Capacity is in kilograms. Put a vehicle in maintenance to keep it off the schedule.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <div class="grid grid-cols-2 gap-4">
                        <FormField label="Plate" for="v-plate" :error="form.errors.plate"><Input id="v-plate" v-model="form.plate" required /></FormField>
                        <FormField label="Type" for="v-type"><Input id="v-type" v-model="form.vehicle_type" placeholder="Truck, van…" /></FormField>
                    </div>
                    <FormField label="Description" for="v-desc" :error="form.errors.description"><Input id="v-desc" v-model="form.description" placeholder="Isuzu Elf, 6 wheeler" required /></FormField>
                    <div class="grid grid-cols-2 gap-4">
                        <FormField label="Capacity (kg)" for="v-cap" :error="form.errors.capacity_kg"><Input id="v-cap" v-model="form.capacity_kg" type="number" min="0" step="0.01" /></FormField>
                        <FormField label="Usual driver" for="v-drv"><Input id="v-drv" v-model="form.driver" /></FormField>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <FormField label="Odometer (km)" for="v-odo" :error="form.errors.odometer_km"><Input id="v-odo" v-model="form.odometer_km" type="number" min="0" /></FormField>
                        <FormField label="Next service" for="v-next"><Input id="v-next" v-model="form.next_service_date" type="date" /></FormField>
                    </div>
                    <FormField label="Service note" for="v-note"><Input id="v-note" v-model="form.service_note" placeholder="Brake overhaul, LTO renewal…" /></FormField>
                    <FormField v-if="editing" label="Status" for="v-status" :error="form.errors.status"><NativeSelect id="v-status" v-model="form.status" :options="statuses.map((s) => ({ value: s, label: label(s) }))" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-vehicle">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
