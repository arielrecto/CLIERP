<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, UserRound, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import type { RecordAction } from '@/components/foundation/record/actions';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import LineEditor from '@/components/sales/LineEditor.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney, label } from '@/lib/format';

type FormLine = { product_id: string; quantity: string; unit_price: string; unit_id?: string; unit?: string | null };
type Line = { product_id: number; sku: string | null; name: string | null; unit: string | null; unit_id: number | null; quantity: string; free: string; price: string; amount: string; rule: string | null; delivered: string };
type Order = {
    id: number; number: string; customer: string | null; customer_id: number; date: string; delivery_date: string | null; status: string; warehouse_id: number | null; warehouse: string | null;
    address: string | null; notes: string | null; from_quote: boolean; salesperson_id: number | null; subtotal: string; tax: string; total: string; lines: Line[];
    invoices: { id: number; number: string; date: string; status: string; total: string }[]; trail?: TrailStep[];
};
const props = defineProps<{
    order: Order | null; warehouses: { id: number; code: string; name: string; is_default?: boolean }[]; salespeople: { id: number; name: string }[]; viaLogistics: boolean;
    customers?: { id: number; name: string; type: string }[]; products?: { id: number; sku: string; name: string; list_price: string; unit: string | null; unit_id?: number; units?: { id: number; unit: string; factor: string }[] }[]; today?: string;
}>();
const isNew = computed(() => props.order === null);
const BLANK: Order = {
    id: 0, number: '', customer: null, customer_id: 0, date: '', delivery_date: null, status: 'draft', warehouse_id: props.warehouses.find((w) => w.is_default)?.id ?? null, warehouse: null,
    address: null, notes: null, from_quote: false, salesperson_id: null, subtotal: '0', tax: '0', total: '0', lines: [], invoices: [],
};
const { can } = usePermissions();
const o = computed(() => props.order ?? BLANK);
const money = (v: string | number) => formatMoney(Number(v));
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const canEdit = computed(() => (isNew.value || o.value.status === 'draft') && can('sales.orders.create'));
const canDeliver = computed(() => ['approved', 'partially_delivered'].includes(o.value.status) && o.value.lines.some((l) => Number(l.delivered) < Number(l.quantity) + Number(l.free) - 1e-9) && can('sales.orders.deliver'));
const tabs = computed(() => isNew.value ? [] : [{ key: 'lines', label: 'Items' }, { key: 'invoices', label: 'Invoices' }, { key: 'details', label: 'Details' }]);
const tab = ref('lines');

const fields = () => ({
    salesperson_id: o.value.salesperson_id ? String(o.value.salesperson_id) : '', delivery_date: o.value.delivery_date ?? '', warehouse_id: o.value.warehouse_id ? String(o.value.warehouse_id) : '',
    delivery_address: o.value.address ?? '', notes: o.value.notes ?? '',
    contact_id: isNew.value ? '' : String(o.value.customer_id), order_date: isNew.value ? (props.today ?? '') : o.value.date,
    // A rule-priced line stays on the rules (blank price) so a new quantity re-prices it; a typed price stays typed.
    lines: isNew.value ? [{ product_id: '', quantity: '', unit_price: '' }] : o.value.lines.map((l) => ({ product_id: String(l.product_id), quantity: String(Number(l.quantity)), unit_price: l.rule ? '' : String(Number(l.price)), unit_id: l.unit_id ? String(l.unit_id) : undefined, unit: l.unit })) as FormLine[],
});
// One form holds the header and the item lines, new or saved, so any change brings up Save.
const form = useRecordForm(() => o.value.id, fields);
const subtotal = ref(0);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
form.transform((d) => ({
    ...d, salesperson_id: d.salesperson_id || null, delivery_date: d.delivery_date || null, warehouse_id: d.warehouse_id || null, delivery_address: d.delivery_address || null, notes: d.notes || null,
    ...(canEdit.value ? { lines: d.lines.filter((l) => l.product_id && l.quantity).map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_price: l.unit_price || null, unit_id: l.unit_id ? Number(l.unit_id) : null })) } : { lines: undefined, contact_id: undefined, order_date: undefined }),
}));
const save = () => isNew.value
    ? form.post('/sales/orders')
    : form.put(`/sales/orders/${o.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/sales/orders'); return; } form.reset(); form.clearErrors(); };
const act = (a: string) => router.post(`/sales/orders/${o.value.id}/${a}`, {}, { preserveScroll: true });
const actions = computed<RecordAction[]>(() => [
    { label: 'Cancel order', testid: 'cancel-order', when: ['draft', 'approved'].includes(o.value.status) && can('sales.orders.create'), confirm: `${o.value.number} stays on file as cancelled.`, run: () => act('cancel') },
]);
</script>

<template>
    <Head :title="isNew ? 'New sales order' : o.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :actions="actions" :history="isNew ? null : { type: 'sales_order', id: o.id }" v-model:tab="tab" :title="isNew ? 'New sales order' : o.number" tone="pink" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/orders" class="underline">Sales orders</Link> / {{ isNew ? 'New' : o.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="UserRound"><Link :href="`/contacts/${o.customer_id}`" class="underline">{{ o.customer }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ o.date }}<template v-if="o.delivery_date"> · deliver by {{ o.delivery_date }}</template><template v-if="o.from_quote"> · from a quotation</template></RecordLine>
                <RecordLine :icon="Wallet">{{ money(o.total) }} <span class="text-muted-foreground">incl. VAT</span></RecordLine>
            </template>
            <template v-if="!isNew && o.trail" #trail><RecordTrail :steps="o.trail" current="order" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="o.status" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="o.lines.some((l) => Number(l.delivered) > 0) && can('sales.invoices.create')" size="sm" variant="outline" as-child><Link :href="`/sales/invoices/create?order=${o.id}`" data-testid="invoice-order">Invoice</Link></Button>
                    <Button v-if="o.status === 'draft' && can('sales.orders.approve')" size="sm" data-testid="approve-order" @click="act('approve')">Approve</Button>
                    <Button v-if="canDeliver && viaLogistics" size="sm" data-testid="send-order" @click="act('send')">Send to Logistics</Button>
                    <Button v-if="canDeliver && !viaLogistics" size="sm" data-testid="deliver-order" @click="act('deliver')">Deliver now</Button>
                </div>
            </template>

            <template v-if="isNew || tab === 'details'">
                <RecordSection title="Order">
                    <RecordField v-if="canEdit && customers" v-model="form.contact_id" label="Customer" type="select" :options="[{ value: '', label: 'Choose a customer…' }, ...(customers ?? []).map((c) => ({ value: String(c.id), label: c.name }))]" :error="form.errors.contact_id" />
                    <RecordField v-else :model-value="o.customer ?? ''" label="Customer" readonly />
                    <RecordField v-if="canEdit" v-model="form.order_date" label="Order date" type="date" :error="form.errors.order_date" />
                    <RecordField v-else :model-value="o.date" label="Order date" readonly />
                    <RecordField v-if="salespeople.length" v-model="form.salesperson_id" label="Salesperson" type="select" :options="[{ value: '', label: 'None' }, ...salespeople.map((s) => ({ value: String(s.id), label: s.name }))]" :readonly="!canEdit" :error="form.errors.salesperson_id" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft order can be changed.</p>
                </RecordSection>
                <RecordSection title="Delivery">
                    <RecordField v-model="form.delivery_date" label="Deliver by" type="date" :readonly="!canEdit" :error="form.errors.delivery_date" />
                    <RecordField v-if="warehouses.length" v-model="form.warehouse_id" label="From warehouse" type="select" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" :readonly="!canEdit" :error="form.errors.warehouse_id" />
                    <RecordField v-model="form.delivery_address" label="Delivery address" placeholder="Customer's delivery address" :readonly="!canEdit" />
                </RecordSection>
                <RecordSection v-if="isNew" title="Items">
                    <p class="text-sm text-muted-foreground">Leave a price blank to use the price rules. Type one to override them.</p>
                    <LineEditor v-model="form.lines" v-model:subtotal="subtotal" :products="products ?? []" :customer-id="form.contact_id" :error="lineErrors" />
                    <RecordTotals :rows="[{ label: 'Subtotal before VAT', value: money(subtotal) }]" />
                    <p class="text-right text-xs text-muted-foreground">VAT is added per item when the order is saved.</p>
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines' && canEdit && products" title="Items">
                <p class="text-sm text-muted-foreground">Double-click an item to change it. Leave a price blank to use the price rules; type one to override them.</p>
                <LineEditor v-model="form.lines" v-model:subtotal="subtotal" :products="products" :customer-id="form.contact_id" :error="lineErrors" />
                <RecordTotals v-if="form.isDirty" :rows="[{ label: 'Subtotal before VAT', value: money(subtotal) }]" />
                <RecordTotals v-else :rows="[{ label: 'Subtotal', value: money(o.subtotal) }, { label: 'VAT', value: money(o.tax) }, { label: 'Total', value: money(o.total) }]" />
            </RecordSection>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[560px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Ordered</th><th class="py-2 text-right font-medium">Delivered</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, i) in o.lines" :key="i" class="border-t"><td class="py-2">{{ l.name }}<span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></td><td class="py-2 text-right tabular-nums">{{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span></td><td class="py-2 text-right tabular-nums">{{ qty(l.delivered) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(o.subtotal) }, { label: 'VAT', value: money(o.tax) }, { label: 'Total', value: money(o.total) }]" />
            </RecordSection>

            <RecordSection v-else title="Invoices">
                <p v-if="!o.invoices.length" class="text-sm text-muted-foreground">No invoice made from this order yet.</p>
                <ul class="grid gap-1 text-sm"><li v-for="i in o.invoices" :key="i.id" class="flex flex-wrap items-center gap-4"><span class="font-mono">{{ i.number }}</span><span>{{ i.date }}</span><span class="tabular-nums">{{ money(i.total) }}</span><StatusPill :status="i.status" /></li></ul>
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.document" class="mt-3 text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>
    </div>
</template>
