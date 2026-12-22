<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import LineEditor from '@/components/sales/LineEditor.vue';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { sku: string | null; name: string | null; unit: string | null; quantity: string; free: string; price: string; amount: string; rule: string | null; delivered: string };
type Order = { id: number; number: string; customer: string | null; date: string; delivery_date: string | null; status: string; warehouse: string | null; address: string | null; notes: string | null; from_quote: boolean; subtotal: string; tax: string; total: string; lines: Line[] };
const props = defineProps<{
    filters: { status: string }; statuses: string[]; orders: Paginated<Order>; viaLogistics: boolean;
    customers: { id: number; name: string; type: string }[]; products: { id: number; sku: string; name: string; list_price: string; unit: string | null }[];
    warehouses: { id: number; code: string; name: string; is_default: boolean }[]; salespeople: { id: number; name: string }[]; today: string;
}>();
const { can } = usePermissions();
const status = ref(props.filters.status);
const run = () => router.get('/sales/orders', status.value ? { status: status.value } : {}, { preserveState: true, replace: true });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const open = ref(false);
const form = useForm({
    contact_id: '', salesperson_id: '', order_date: props.today, delivery_date: '', warehouse_id: String(props.warehouses.find((w) => w.is_default)?.id ?? ''), delivery_address: '', notes: '',
    lines: [{ product_id: '', quantity: '', unit_price: '' }],
});
const save = () => form.transform((d) => ({ ...d, salesperson_id: d.salesperson_id || null, delivery_date: d.delivery_date || null, warehouse_id: d.warehouse_id || null, delivery_address: d.delivery_address || null, notes: d.notes || null, lines: d.lines.filter((l) => l.product_id && l.quantity).map((l) => ({ ...l, unit_price: l.unit_price || null })) }))
    .post('/sales/orders', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const act = (o: Order, a: string) => router.post(`/sales/orders/${o.id}/${a}`, {}, { preserveScroll: true });
const left = (o: Order) => o.lines.some((l) => Number(l.delivered) < Number(l.quantity) + Number(l.free) - 1e-9);
</script>

<template>
    <Head title="Sales orders" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Sales orders" description="Approving an order checks credit and stock, then sets the stock aside. Deliveries are made in Logistics, or straight from here when Logistics is off.">
            <Button v-if="can('sales.orders.create')" data-testid="new-order" @click="open = true"><Plus /> New sales order</Button>
        </PageHeader>
        <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" @update:model-value="run" />

        <div class="grid gap-3">
            <article v-for="o in orders.data" :key="o.id" class="rounded-2xl border bg-card p-4" :data-testid="`order-${o.number}`">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h3 class="font-heading text-base font-semibold">{{ o.number }} <span class="font-normal text-muted-foreground">· {{ o.customer }}</span></h3><p class="text-sm text-muted-foreground">{{ o.date }}{{ o.delivery_date ? `, deliver by ${o.delivery_date}` : '' }}{{ o.warehouse ? ` · from ${o.warehouse}` : '' }}{{ o.from_quote ? ' · from a quotation' : '' }}</p></div>
                    <div class="flex items-center gap-3"><b class="tabular-nums">{{ formatMoney(Number(o.total)) }}</b><StatusPill :status="o.status" /></div>
                </div>
                <ul class="mt-3 grid gap-1 text-sm">
                    <li v-for="(l, i) in o.lines" :key="i" class="flex justify-between gap-3"><span>{{ l.name }} × {{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span><span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></span><span class="tabular-nums">{{ formatMoney(Number(l.amount)) }}</span></li>
                </ul>
                <p class="mt-2 text-right text-xs text-muted-foreground">Subtotal {{ formatMoney(Number(o.subtotal)) }} · VAT {{ formatMoney(Number(o.tax)) }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Button v-if="o.status === 'draft' && can('sales.orders.approve')" size="sm" :data-testid="`approve-${o.number}`" @click="act(o, 'approve')">Approve</Button>
                    <Button v-if="['approved', 'partially_delivered'].includes(o.status) && left(o) && viaLogistics && can('sales.orders.deliver')" size="sm" :data-testid="`send-${o.number}`" @click="act(o, 'send')">Send to Logistics</Button>
                    <Button v-if="['approved', 'partially_delivered'].includes(o.status) && left(o) && !viaLogistics && can('sales.orders.deliver')" size="sm" :data-testid="`deliver-${o.number}`" @click="act(o, 'deliver')">Deliver now</Button>
                    <Button v-if="['draft', 'approved'].includes(o.status) && can('sales.orders.create')" size="sm" variant="ghost" :data-testid="`cancel-${o.number}`" @click="act(o, 'cancel')">Cancel</Button>
                </div>
            </article>
            <p v-if="!orders.data.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No sales orders yet.</p>
        </div>
        <Pagination :page="orders" />
        <p v-if="$page.props.errors?.document" class="text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>New sales order</DialogTitle><DialogDescription>Leave a price blank to use the price rules. Type one to override them.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Customer" for="o-cust" :error="form.errors.contact_id"><NativeSelect id="o-cust" v-model="form.contact_id" :options="[{ value: '', label: 'Choose a customer…' }, ...customers.map((c) => ({ value: String(c.id), label: c.name }))]" /></FormField>
                    <FormField v-if="salespeople.length" label="Salesperson" for="o-sp" :error="form.errors.salesperson_id"><NativeSelect id="o-sp" v-model="form.salesperson_id" :options="[{ value: '', label: 'None' }, ...salespeople.map((s) => ({ value: String(s.id), label: s.name }))]" /></FormField>
                    <FormField v-if="salespeople.length" label="Salesperson" for="o-sp" :error="form.errors.salesperson_id"><NativeSelect id="o-sp" v-model="form.salesperson_id" :options="[{ value: '', label: 'None' }, ...salespeople.map((s) => ({ value: String(s.id), label: s.name }))]" /></FormField>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField label="Order date" for="o-date"><Input id="o-date" v-model="form.order_date" type="date" required /></FormField>
                        <FormField label="Deliver by" for="o-by" :error="form.errors.delivery_date"><Input id="o-by" v-model="form.delivery_date" type="date" /></FormField>
                        <FormField v-if="warehouses.length" label="From warehouse" for="o-wh" :error="form.errors.warehouse_id"><NativeSelect id="o-wh" v-model="form.warehouse_id" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    </div>
                    <FormField label="Delivery address" for="o-addr"><Input id="o-addr" v-model="form.delivery_address" placeholder="Leave blank to use the customer's delivery address" /></FormField>
                    <LineEditor v-model="form.lines" :products="products" :customer-id="form.contact_id" :error="form.errors.lines" />
                    <FormField label="Notes" for="o-notes"><Input id="o-notes" v-model="form.notes" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-order">Create order</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
