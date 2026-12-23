<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Gauge, Truck, User } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';

const props = defineProps<{ vehicle: { id: number; plate: string; description: string; type: string | null; capacity: string | null; driver: string | null; status: string; odometer: number; next_service: string | null; service_note: string | null; active: boolean }; statuses: string[] }>();
const { can } = usePermissions();
const v = computed(() => props.vehicle);
const canEdit = computed(() => can('logistics.vehicles.manage'));
const tabs = [{ key: 'general', label: 'General' }];
const tab = ref('general');

const fields = () => ({
    plate: v.value.plate, description: v.value.description, vehicle_type: v.value.type ?? '', capacity_kg: v.value.capacity ? String(Number(v.value.capacity)) : '', driver: v.value.driver ?? '',
    odometer_km: String(v.value.odometer), next_service_date: v.value.next_service ?? '', service_note: v.value.service_note ?? '', status: v.value.status, is_active: v.value.active,
});
const form = useForm(fields());
const save = () => form.transform((d) => ({ ...d, vehicle_type: d.vehicle_type || null, capacity_kg: d.capacity_kg || null, driver: d.driver || null, next_service_date: d.next_service_date || null, service_note: d.service_note || null }))
    .put(`/logistics/vehicles/${v.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
</script>

<template>
    <Head :title="v.plate" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" v-model:title="form.plate" :editable="canEdit" :title-error="form.errors.plate" :initials="v.plate.slice(0, 2)" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/logistics/vehicles" class="underline">Vehicles</Link> / {{ v.plate }}</p></template>
            <template #lines>
                <RecordLine :icon="Truck">{{ v.description }}<template v-if="v.type"> · {{ label(v.type) }}</template></RecordLine>
                <RecordLine v-if="v.driver" :icon="User">{{ v.driver }}</RecordLine>
                <RecordLine :icon="Gauge">{{ v.odometer.toLocaleString('en-PH') }} km<template v-if="v.capacity"> · {{ Number(v.capacity).toLocaleString('en-PH') }} kg capacity</template></RecordLine>
            </template>
            <template #status><StatusPill :status="v.status" /></template>

            <RecordSection title="Vehicle">
                <RecordField v-model="form.description" label="Description" :readonly="!canEdit" :error="form.errors.description" />
                <RecordField v-model="form.vehicle_type" label="Type" placeholder="Truck, van…" :readonly="!canEdit" />
                <RecordField v-model="form.capacity_kg" label="Capacity (kg)" type="number" step="0.01" :readonly="!canEdit" :error="form.errors.capacity_kg" />
                <RecordField v-model="form.driver" label="Usual driver" :readonly="!canEdit" />
                <RecordField v-model="form.status" label="Status" type="select" :options="statuses.map((s) => ({ value: s, label: label(s) }))" :readonly="!canEdit" :error="form.errors.status" hint="A vehicle on the road is freed by finishing its delivery." />
                <RecordField v-model="form.is_active" label="Active" type="checkbox" :readonly="!canEdit" />
            </RecordSection>
            <RecordSection title="Service">
                <RecordField v-model="form.odometer_km" label="Odometer (km)" type="number" :readonly="!canEdit" :error="form.errors.odometer_km" />
                <RecordField v-model="form.next_service_date" label="Next service" type="date" :readonly="!canEdit" :error="form.errors.next_service_date" />
                <RecordField v-model="form.service_note" label="Service note" placeholder="Brake overhaul, LTO renewal…" :readonly="!canEdit" />
            </RecordSection>
        </RecordSheet>
    </div>
</template>
