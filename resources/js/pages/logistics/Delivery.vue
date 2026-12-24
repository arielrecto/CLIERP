<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, MapPin, Truck } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordLines, { type DocLine } from '@/components/foundation/record/RecordLines.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import type { RecordAction } from '@/components/foundation/record/actions';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';

type Delivery = {
    id: number; number: string; status: string; customer: string; address: string; phone: string | null; reference: string | null; warehouse: string | null; vehicle_id: number | null; vehicle: string | null;
    driver: string | null; date: string; time: string | null; weight: string | null; notes: string | null; failure_reason: string | null;
    lines: { sku: string | null; name: string | null; unit: string | null; quantity: string }[];
};
const props = defineProps<{
    delivery: Delivery | null; vehicles: { id: number; plate: string; description: string; driver: string | null; status: string }[];
    warehouses?: { id: number; code: string; name: string; is_default: boolean }[]; products?: { id: number; sku: string; name: string }[]; today?: string;
}>();
const isNew = computed(() => props.delivery === null);
const BLANK: Delivery = {
    id: 0, number: '', status: 'draft', customer: '', address: '', phone: null, reference: null, warehouse: null, vehicle_id: null, vehicle: null, driver: null, date: props.today ?? '', time: null,
    weight: null, notes: null, failure_reason: null, lines: [],
};
const { can } = usePermissions();
const d = computed(() => props.delivery ?? BLANK);
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
// The slot (vehicle, driver, date, time) can change until the goods are on the road.
const canSchedule = computed(() => ['draft', 'ready', 'loading', 'failed'].includes(d.value.status) && can('logistics.deliveries.dispatch'));
const tabs = computed(() => isNew.value ? [] : [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }]);
const tab = ref('details');

const fields = () => ({ vehicle_id: d.value.vehicle_id ? String(d.value.vehicle_id) : '', driver: d.value.driver ?? '', date: d.value.date, time: d.value.time ?? '' });
const form = useRecordForm(() => d.value.id, fields);
const vehicleOptions = computed(() => [{ value: '', label: 'No vehicle yet' }, ...props.vehicles.map((v) => ({ value: String(v.id), label: `${v.plate} · ${v.description}${v.status === 'maintenance' ? ' (maintenance)' : ''}` }))]);
const save = () => form.transform((x) => ({ ...x, vehicle_id: x.vehicle_id || null, driver: x.driver || null, time: x.time || null }))
    .post(`/logistics/deliveries/${d.value.id}/schedule`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
// A new delivery: who gets what, from which warehouse, and when. Quantities are in each item's base unit.
const newForm = useForm({
    customer_name: '', address: '', phone: '', reference: '', warehouse_id: String(props.warehouses?.find((w) => w.is_default)?.id ?? props.warehouses?.[0]?.id ?? ''),
    scheduled_for: props.today ?? '', scheduled_time: '', weight_kg: '', notes: '',
});
const newLines = ref<DocLine[]>([{ product_id: '', quantity: '', unit_price: '', tax_rate: '0' }]);
const lineErrors = computed(() => Object.entries(newForm.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
newForm.transform((x) => ({
    ...x, phone: x.phone || null, reference: x.reference || null, scheduled_time: x.scheduled_time || null, weight_kg: x.weight_kg || null, notes: x.notes || null,
    lines: newLines.value.filter((l) => l.product_id && l.quantity).map((l) => ({ product_id: Number(l.product_id), quantity: l.quantity })),
}));
const create = () => newForm.post('/logistics/deliveries');
const post = (action: string) => router.post(`/logistics/deliveries/${d.value.id}/${action}`, {}, { preserveScroll: true });
const actions = computed<RecordAction[]>(() => [
    { label: 'Mark failed', testid: 'fail-delivery', when: ['loading', 'in_transit'].includes(d.value.status) && can('logistics.deliveries.dispatch'), run: () => (failing.value = true) },
    { label: 'Cancel delivery', testid: 'cancel-delivery', when: ['draft', 'ready', 'failed'].includes(d.value.status) && can('logistics.deliveries.create'), confirm: `${d.value.number} stays on file as cancelled.`, run: () => post('cancel') },
]);

const failing = ref(false);
const fail = useForm({ reason: '' });
const saveFail = () => fail.post(`/logistics/deliveries/${d.value.id}/fail`, { preserveScroll: true, onSuccess: () => { failing.value = false; fail.reset(); } });
</script>

<template>
    <Head :title="isNew ? 'New delivery' : d.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :actions="actions" :history="isNew ? null : { type: 'delivery', id: d.id }" v-model:tab="tab" :title="isNew ? 'New delivery' : d.number" tone="sage" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="isNew ? newForm.processing : form.processing" @save="isNew ? create() : save()" @discard="isNew ? router.visit('/logistics/deliveries') : discard()">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/logistics/deliveries" class="underline">Deliveries</Link> / {{ isNew ? 'New' : d.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="MapPin">{{ d.customer }} · {{ d.address }}</RecordLine>
                <RecordLine :icon="CalendarDays">{{ d.date }}<template v-if="d.time"> {{ d.time }}</template><template v-if="d.warehouse"> · from {{ d.warehouse }}</template></RecordLine>
                <RecordLine :icon="Truck">{{ d.vehicle ?? 'No vehicle yet' }}<template v-if="d.driver"> · {{ d.driver }}</template></RecordLine>
            </template>
            <template v-if="!isNew" #status>
                <StatusPill :status="d.status" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="d.status === 'draft' && can('logistics.deliveries.create')" size="sm" data-testid="ready-delivery" @click="post('ready')">Make ready</Button>
                    <Button v-if="d.status === 'ready' && can('logistics.deliveries.dispatch')" size="sm" data-testid="load-delivery" @click="post('load')">Start loading</Button>
                    <Button v-if="d.status === 'loading' && can('logistics.deliveries.dispatch')" size="sm" data-testid="dispatch-delivery" @click="post('dispatch')">Send out</Button>
                    <Button v-if="d.status === 'in_transit' && can('logistics.deliveries.dispatch')" size="sm" data-testid="complete-delivery" @click="post('complete')">Mark delivered</Button>
                </div>
            </template>

            <template v-if="isNew">
                <RecordSection title="Customer">
                    <RecordField v-model="newForm.customer_name" label="Customer" :error="newForm.errors.customer_name" testid="d-customer" />
                    <RecordField v-model="newForm.address" label="Delivery address" :error="newForm.errors.address" />
                    <RecordField v-model="newForm.phone" label="Phone" :error="newForm.errors.phone" />
                    <RecordField v-model="newForm.reference" label="Order reference" placeholder="Sales order no." :error="newForm.errors.reference" />
                </RecordSection>
                <RecordSection title="Schedule">
                    <RecordField v-model="newForm.warehouse_id" label="From warehouse" type="select" :options="(warehouses ?? []).map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" :error="newForm.errors.warehouse_id" />
                    <RecordField v-model="newForm.scheduled_for" label="Date" type="date" :error="newForm.errors.scheduled_for" />
                    <RecordField v-model="newForm.scheduled_time" label="Time" type="time" :error="newForm.errors.scheduled_time" />
                    <RecordField v-model="newForm.weight_kg" label="Load weight (kg)" type="number" step="0.01" :error="newForm.errors.weight_kg" />
                    <RecordField v-model="newForm.notes" label="Notes" :error="newForm.errors.notes" />
                </RecordSection>
                <RecordSection title="Items">
                    <p class="text-sm text-muted-foreground">Quantities are in each item's base unit.</p>
                    <RecordLines v-model="newLines" :products="products ?? []" :error="lineErrors" />
                </RecordSection>
            </template>

            <template v-else-if="tab === 'details'">
                <RecordSection title="Schedule">
                    <RecordField v-model="form.vehicle_id" label="Vehicle" type="select" :options="vehicleOptions" :readonly="!canSchedule" :error="form.errors.vehicle_id" />
                    <RecordField v-model="form.driver" label="Driver" :readonly="!canSchedule" />
                    <RecordField v-model="form.date" label="Date" type="date" :readonly="!canSchedule" :error="form.errors.date" />
                    <RecordField v-model="form.time" label="Time" type="time" :readonly="!canSchedule" />
                    <p v-if="d.status === 'failed'" class="text-sm text-muted-foreground">Saving a new schedule puts this delivery back to draft.</p>
                </RecordSection>
                <RecordSection title="Customer">
                    <RecordField :model-value="d.customer" label="Customer" readonly />
                    <RecordField :model-value="d.address" label="Address" readonly />
                    <RecordField v-if="d.phone" :model-value="d.phone" label="Phone" readonly />
                    <RecordField v-if="d.reference" :model-value="d.reference" label="Order reference" readonly />
                    <RecordField v-if="d.weight" :model-value="`${qty(d.weight)} kg`" label="Load weight" readonly />
                    <RecordField v-if="d.notes" :model-value="d.notes" label="Notes" readonly />
                    <RecordField v-if="d.failure_reason" :model-value="d.failure_reason" label="Why it failed" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else title="Items">
                <ul class="grid gap-1 text-sm"><li v-for="(l, i) in d.lines" :key="i" class="flex justify-between gap-3 border-t py-2"><span><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</span><span class="tabular-nums">{{ qty(l.quantity) }} {{ l.unit }}</span></li></ul>
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.delivery" class="mt-3 text-sm text-destructive" role="alert" data-testid="delivery-error">{{ $page.props.errors.delivery }}</p>

        <Dialog v-model:open="failing">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Mark {{ d.number }} as failed</DialogTitle><DialogDescription>The goods stay in the warehouse and the reserved stock is released.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveFail">
                    <FormField label="What went wrong" for="f-why" :error="fail.errors.reason"><Input id="f-why" v-model="fail.reason" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="failing = false">Cancel</Button><Button type="submit" :disabled="fail.processing" data-testid="save-fail">Mark failed</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
