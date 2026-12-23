<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';
import type { Paginated } from '@/types';

type Delivery = {
    id: number; number: string; status: string; customer: string; address: string; phone: string | null; reference: string | null; warehouse: string | null;
    vehicle_id: number | null; vehicle: string | null; driver: string | null; date: string; time: string | null; weight: string | null; notes: string | null; failure_reason: string | null;
    lines: { sku: string | null; name: string | null; unit: string | null; quantity: string }[];
};
const props = defineProps<{
    filters: { status: string };
    deliveries: Paginated<Delivery>;
    warehouses: { id: number; code: string; name: string; is_default: boolean }[];
    vehicles: { id: number; plate: string; description: string; driver: string | null; status: string }[];
    products: { id: number; sku: string; name: string }[];
    today: string;
}>();
const { can } = usePermissions();
const statuses = ['draft', 'ready', 'loading', 'in_transit', 'delivered', 'failed', 'cancelled'];
const status = ref(props.filters.status);
const pick = () => router.get('/logistics/deliveries', status.value ? { status: status.value } : {}, { preserveState: true, replace: true });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });

const createOpen = ref(false);
const form = useForm({
    customer_name: '', address: '', phone: '', reference: '', warehouse_id: String(props.warehouses.find((w) => w.is_default)?.id ?? props.warehouses[0]?.id ?? ''),
    scheduled_for: props.today, scheduled_time: '', weight_kg: '', notes: '', lines: [{ product_id: '', quantity: '' }],
});
const create = () => form.transform((d) => ({ ...d, phone: d.phone || null, reference: d.reference || null, scheduled_time: d.scheduled_time || null, weight_kg: d.weight_kg || null, notes: d.notes || null, lines: d.lines.filter((l) => l.product_id && l.quantity) }))
    .post('/logistics/deliveries', { preserveScroll: true, onSuccess: () => { createOpen.value = false; form.reset(); } });

const post = (d: Delivery, action: string) => router.post(`/logistics/deliveries/${d.id}/${action}`, {}, { preserveScroll: true });

const schedOpen = ref<Delivery | null>(null);
const sched = useForm({ vehicle_id: '', driver: '', date: '', time: '' });
function startSchedule(d: Delivery) { schedOpen.value = d; sched.clearErrors(); sched.vehicle_id = String(d.vehicle_id ?? ''); sched.driver = d.driver ?? ''; sched.date = d.date; sched.time = d.time ?? ''; }
const saveSchedule = () => schedOpen.value && sched.transform((x) => ({ ...x, vehicle_id: x.vehicle_id || null, driver: x.driver || null, time: x.time || null })).post(`/logistics/deliveries/${schedOpen.value.id}/schedule`, { preserveScroll: true, onSuccess: () => (schedOpen.value = null) });
const vehicleOptions = computed(() => [{ value: '', label: 'No vehicle yet' }, ...props.vehicles.map((v) => ({ value: String(v.id), label: `${v.plate} · ${v.description}${v.status === 'maintenance' ? ' (maintenance)' : ''}` }))]);

const failing = ref<Delivery | null>(null);
const fail = useForm({ reason: '' });
const saveFail = () => failing.value && fail.post(`/logistics/deliveries/${failing.value.id}/fail`, { preserveScroll: true, onSuccess: () => { failing.value = null; fail.reset(); } });
</script>

<template>
    <Head title="Deliveries" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Deliveries" description="Delivery receipts from draft to the customer's door. Making one ready sets the stock aside; stock leaves the warehouse only when it is delivered.">
            <Button v-if="can('logistics.deliveries.create')" data-testid="new-delivery" @click="createOpen = true"><Plus /> New delivery</Button>
        </PageHeader>
        <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" @update:model-value="pick" />

        <div class="grid gap-3">
            <article v-for="d in deliveries.data" :key="d.id" class="rounded-2xl border bg-card p-4" :data-testid="`delivery-${d.number}`">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-heading text-base font-semibold"><Link :href="`/logistics/deliveries/${d.id}`" class="hover:underline" data-testid="delivery-link">{{ d.number }}</Link> <span class="font-normal text-muted-foreground">· {{ d.customer }}</span></h3>
                        <p class="text-sm text-muted-foreground">{{ d.address }}{{ d.phone ? ` · ${d.phone}` : '' }}{{ d.reference ? ` · Ref ${d.reference}` : '' }}</p>
                    </div>
                    <StatusPill :status="d.status" />
                </div>
                <ul class="mt-3 flex flex-wrap gap-2 text-sm"><li v-for="(l, i) in d.lines" :key="i" class="rounded-full bg-muted px-3 py-1">{{ l.name }} × {{ qty(l.quantity) }} {{ l.unit }}</li></ul>
                <p class="mt-3 text-sm text-muted-foreground">From {{ d.warehouse }} · {{ d.date }}{{ d.time ? ` ${d.time}` : '' }} · {{ d.vehicle ?? 'No vehicle yet' }}{{ d.driver ? ` · ${d.driver}` : '' }}{{ d.weight ? ` · ${qty(d.weight)} kg` : '' }}</p>
                <p v-if="d.failure_reason" class="mt-1 text-sm text-destructive">Failed: {{ d.failure_reason }}</p>
                <div v-if="can('logistics.deliveries.create') || can('logistics.deliveries.dispatch')" class="mt-3 flex flex-wrap gap-2">
                    <Button v-if="d.status === 'draft' && can('logistics.deliveries.create')" size="sm" :data-testid="`ready-${d.number}`" @click="post(d, 'ready')">Make ready</Button>
                    <Button v-if="['draft', 'ready', 'loading', 'failed'].includes(d.status) && can('logistics.deliveries.dispatch')" size="sm" variant="outline" :data-testid="`schedule-${d.number}`" @click="startSchedule(d)">{{ d.status === 'failed' ? 'Reschedule' : 'Schedule' }}</Button>
                    <Button v-if="d.status === 'ready' && can('logistics.deliveries.dispatch')" size="sm" :data-testid="`load-${d.number}`" @click="post(d, 'load')">Start loading</Button>
                    <Button v-if="d.status === 'loading' && can('logistics.deliveries.dispatch')" size="sm" :data-testid="`dispatch-${d.number}`" @click="post(d, 'dispatch')">Send out</Button>
                    <Button v-if="d.status === 'in_transit' && can('logistics.deliveries.dispatch')" size="sm" :data-testid="`complete-${d.number}`" @click="post(d, 'complete')">Mark delivered</Button>
                    <Button v-if="['loading', 'in_transit'].includes(d.status) && can('logistics.deliveries.dispatch')" size="sm" variant="outline" @click="failing = d">Mark failed</Button>
                    <Button v-if="['draft', 'ready', 'failed'].includes(d.status) && can('logistics.deliveries.create')" size="sm" variant="ghost" @click="post(d, 'cancel')"><Trash2 /> Cancel</Button>
                </div>
            </article>
            <p v-if="!deliveries.data.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No deliveries here yet.</p>
        </div>
        <Pagination :page="deliveries" />
        <p v-if="$page.props.errors?.delivery" class="text-sm text-destructive" role="alert" data-testid="delivery-error">{{ $page.props.errors.delivery }}</p>

        <Dialog v-model:open="createOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>New delivery</DialogTitle><DialogDescription>Who gets what, from which warehouse, and when. Quantities are in each item's base unit.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="create">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Customer" for="d-cust" :error="form.errors.customer_name"><Input id="d-cust" v-model="form.customer_name" required /></FormField>
                        <FormField label="Phone" for="d-phone"><Input id="d-phone" v-model="form.phone" /></FormField>
                    </div>
                    <FormField label="Delivery address" for="d-addr" :error="form.errors.address"><Input id="d-addr" v-model="form.address" required /></FormField>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField label="From warehouse" for="d-wh" :error="form.errors.warehouse_id"><NativeSelect id="d-wh" v-model="form.warehouse_id" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                        <FormField label="Date" for="d-date" :error="form.errors.scheduled_for"><Input id="d-date" v-model="form.scheduled_for" type="date" required /></FormField>
                        <FormField label="Time" for="d-time"><Input id="d-time" v-model="form.scheduled_time" type="time" /></FormField>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Order reference" for="d-ref"><Input id="d-ref" v-model="form.reference" placeholder="Sales order no." /></FormField>
                        <FormField label="Load weight (kg)" for="d-w" :error="form.errors.weight_kg"><Input id="d-w" v-model="form.weight_kg" type="number" min="0" step="0.01" /></FormField>
                    </div>
                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm font-medium">Items</legend>
                        <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-[1fr_8rem_auto] gap-2">
                            <NativeSelect v-model="l.product_id" :aria-label="`Item ${i + 1}`" :options="[{ value: '', label: 'Choose an item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" />
                            <Input v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="Qty" :aria-label="`Quantity ${i + 1}`" />
                            <Button type="button" variant="ghost" size="icon" aria-label="Remove item" :disabled="form.lines.length === 1" @click="form.lines.splice(i, 1)"><Trash2 /></Button>
                        </div>
                        <p v-if="form.errors.lines" class="text-sm text-destructive">{{ form.errors.lines }}</p>
                        <Button type="button" variant="outline" size="sm" class="justify-self-start" @click="form.lines.push({ product_id: '', quantity: '' })"><Plus /> Add item</Button>
                    </fieldset>
                    <FormField label="Notes" for="d-notes"><Input id="d-notes" v-model="form.notes" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="createOpen = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-delivery">Create delivery</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="schedOpen !== null" @update:open="(v) => !v && (schedOpen = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Schedule {{ schedOpen?.number }}</DialogTitle><DialogDescription>Pick the vehicle, driver and slot. A failed delivery goes back to draft when it is rescheduled.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveSchedule">
                    <FormField label="Vehicle" for="s-veh" :error="sched.errors.vehicle_id ?? $page.props.errors?.delivery"><NativeSelect id="s-veh" v-model="sched.vehicle_id" :options="vehicleOptions" /></FormField>
                    <FormField label="Driver" for="s-drv"><Input id="s-drv" v-model="sched.driver" /></FormField>
                    <div class="grid grid-cols-2 gap-4"><FormField label="Date" for="s-date" :error="sched.errors.date"><Input id="s-date" v-model="sched.date" type="date" required /></FormField><FormField label="Time" for="s-time"><Input id="s-time" v-model="sched.time" type="time" /></FormField></div>
                    <DialogFooter><Button type="button" variant="outline" @click="schedOpen = null">Cancel</Button><Button type="submit" :disabled="sched.processing" data-testid="save-schedule">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="failing !== null" @update:open="(v) => !v && (failing = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Mark {{ failing?.number }} as failed</DialogTitle><DialogDescription>The goods stay in the warehouse and the reserved stock is released.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveFail">
                    <FormField label="What went wrong" for="f-why" :error="fail.errors.reason"><Input id="f-why" v-model="fail.reason" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="failing = null">Cancel</Button><Button type="submit" :disabled="fail.processing" data-testid="save-fail">Mark failed</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
