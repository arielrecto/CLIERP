<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, MapPin, Truck } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';

type Delivery = {
    id: number; number: string; status: string; customer: string; address: string; phone: string | null; reference: string | null; warehouse: string | null; vehicle_id: number | null; vehicle: string | null;
    driver: string | null; date: string; time: string | null; weight: string | null; notes: string | null; failure_reason: string | null;
    lines: { sku: string | null; name: string | null; unit: string | null; quantity: string }[];
};
const props = defineProps<{ delivery: Delivery; vehicles: { id: number; plate: string; description: string; driver: string | null; status: string }[] }>();
const { can } = usePermissions();
const d = computed(() => props.delivery);
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
// The slot (vehicle, driver, date, time) can change until the goods are on the road.
const canSchedule = computed(() => ['draft', 'ready', 'loading', 'failed'].includes(d.value.status) && can('logistics.deliveries.dispatch'));
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }];
const tab = ref('details');

const fields = () => ({ vehicle_id: d.value.vehicle_id ? String(d.value.vehicle_id) : '', driver: d.value.driver ?? '', date: d.value.date, time: d.value.time ?? '' });
const form = useForm(fields());
const vehicleOptions = computed(() => [{ value: '', label: 'No vehicle yet' }, ...props.vehicles.map((v) => ({ value: String(v.id), label: `${v.plate} · ${v.description}${v.status === 'maintenance' ? ' (maintenance)' : ''}` }))]);
const save = () => form.transform((x) => ({ ...x, vehicle_id: x.vehicle_id || null, driver: x.driver || null, time: x.time || null }))
    .post(`/logistics/deliveries/${d.value.id}/schedule`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const post = (action: string) => router.post(`/logistics/deliveries/${d.value.id}/${action}`, {}, { preserveScroll: true });

const failing = ref(false);
const fail = useForm({ reason: '' });
const saveFail = () => fail.post(`/logistics/deliveries/${d.value.id}/fail`, { preserveScroll: true, onSuccess: () => { failing.value = false; fail.reset(); } });
</script>

<template>
    <Head :title="d.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="d.number" :initials="d.customer.slice(0, 2)" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/logistics/deliveries" class="underline">Deliveries</Link> / {{ d.number }}</p></template>
            <template #lines>
                <RecordLine :icon="MapPin">{{ d.customer }} · {{ d.address }}</RecordLine>
                <RecordLine :icon="CalendarDays">{{ d.date }}<template v-if="d.time"> {{ d.time }}</template><template v-if="d.warehouse"> · from {{ d.warehouse }}</template></RecordLine>
                <RecordLine :icon="Truck">{{ d.vehicle ?? 'No vehicle yet' }}<template v-if="d.driver"> · {{ d.driver }}</template></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="d.status" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="d.status === 'draft' && can('logistics.deliveries.create')" size="sm" data-testid="ready-delivery" @click="post('ready')">Make ready</Button>
                    <Button v-if="d.status === 'ready' && can('logistics.deliveries.dispatch')" size="sm" data-testid="load-delivery" @click="post('load')">Start loading</Button>
                    <Button v-if="d.status === 'loading' && can('logistics.deliveries.dispatch')" size="sm" data-testid="dispatch-delivery" @click="post('dispatch')">Send out</Button>
                    <Button v-if="d.status === 'in_transit' && can('logistics.deliveries.dispatch')" size="sm" data-testid="complete-delivery" @click="post('complete')">Mark delivered</Button>
                    <Button v-if="['loading', 'in_transit'].includes(d.status) && can('logistics.deliveries.dispatch')" size="sm" variant="outline" @click="failing = true">Mark failed</Button>
                    <Button v-if="['draft', 'ready', 'failed'].includes(d.status) && can('logistics.deliveries.create')" size="sm" variant="ghost" data-testid="cancel-delivery" @click="post('cancel')">Cancel</Button>
                </div>
            </template>

            <template v-if="tab === 'details'">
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
