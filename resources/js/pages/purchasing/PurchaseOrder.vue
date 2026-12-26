<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, Store, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import type { RecordAction } from '@/components/foundation/record/actions';
import RecordLines, { type DocLine, type LineProduct } from '@/components/foundation/record/RecordLines.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney, label } from '@/lib/format';

type Line = { product_id: number; sku: string; name: string; unit: string | null; unit_id: number | null; quantity: string; unit_price: string; tax_rate: string; amount: string; accepted: string; invoiced: string };
type Order = {
    id: number; number: string; vendor: string; vendor_id: number; date: string; expected: string | null; status: string; subtotal: string; tax_total: string; total: string;
    notes: string | null; decision_note: string | null; payment_term_id: number | null; approver: string | null; can_decide: boolean; lines: Line[];
    receipts: { id: number; number: string; date: string; note: string | null }[];
    invoices: { id: number; number: string; date: string; due: string | null; status: string; total: string; balance: string }[];
    trail: TrailStep[];
};
const props = defineProps<{
    order: Order | null; terms: { id: number; name: string }[];
    vendors?: { id: number; name: string; payment_term_id: number | null }[]; products?: LineProduct[]; today?: string;
}>();
const isNew = computed(() => props.order === null);
const BLANK: Order = {
    id: 0, number: '', vendor: '', vendor_id: 0, date: '', expected: null, status: 'draft', subtotal: '0', tax_total: '0', total: '0', notes: null, decision_note: null,
    payment_term_id: null, approver: null, can_decide: false, lines: [], receipts: [], invoices: [], trail: [],
};
const { can } = usePermissions();
const o = computed(() => props.order ?? BLANK);
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
// Only a draft can still change; once submitted the order stands as approved.
const canEdit = computed(() => (isNew.value || o.value.status === 'draft') && can('purchasing.orders.create'));
const tabs = computed(() => isNew.value ? [] : [{ key: 'lines', label: 'Items' }, { key: 'documents', label: 'Receipts & bills' }, { key: 'details', label: 'Details' }]);
const tab = ref('lines');

// One form holds the header and the item lines, new or saved, so any change brings up Save.
const fields = () => ({
    vendor_id: isNew.value ? '' : String(o.value.vendor_id), order_date: isNew.value ? (props.today ?? '') : o.value.date,
    expected_date: o.value.expected ?? '', payment_term_id: o.value.payment_term_id ? String(o.value.payment_term_id) : '', notes: o.value.notes ?? '',
    lines: (isNew.value ? [{ product_id: '', quantity: '', unit_price: '', tax_rate: '12' }] : o.value.lines.map((l) => ({ product_id: String(l.product_id), quantity: String(Number(l.quantity)), unit_price: String(Number(l.unit_price)), tax_rate: String(Number(l.tax_rate)), unit_id: l.unit_id ? String(l.unit_id) : undefined, unit: l.unit }))) as DocLine[],
});
const form = useRecordForm(() => o.value.id, fields);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
const draftTotals = computed(() => {
    let sub = 0, tax = 0;
    for (const l of form.lines) { const a = Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100; sub += a; tax += Math.round(a * Number(l.tax_rate || 0)) / 100; }
    return { sub, tax, total: sub + tax };
});
const pickVendor = (id: string) => {
    form.vendor_id = id;
    const v = props.vendors?.find((x) => String(x.id) === id);
    if (v?.payment_term_id && !form.payment_term_id) form.payment_term_id = String(v.payment_term_id);
};
form.transform((d) => ({
    ...d, expected_date: d.expected_date || null, payment_term_id: d.payment_term_id || null, notes: d.notes || null,
    lines: d.lines.filter((l) => l.product_id).map((l) => ({ product_id: Number(l.product_id), quantity: l.quantity, unit_price: l.unit_price, tax_rate: l.tax_rate, unit_id: l.unit_id ? Number(l.unit_id) : null })),
}));
const save = () => isNew.value
    ? form.post('/purchasing/orders')
    : form.put(`/purchasing/orders/${o.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/purchasing/orders'); return; } form.reset(); form.clearErrors(); };
const act = (action: string, data: Record<string, string> = {}) => router.post(`/purchasing/orders/${o.value.id}/${action}`, data, { preserveScroll: true });
const actions = computed<RecordAction[]>(() => [
    { label: 'Reject', testid: 'reject-order', when: o.value.can_decide, run: () => (rejecting.value = true) },
    { label: 'Cancel order', testid: 'cancel-order', when: ['draft', 'for_approval', 'approved'].includes(o.value.status) && can('purchasing.orders.cancel'), confirm: `${o.value.number} stays on file as cancelled.`, run: () => act('cancel') },
]);

const rejecting = ref(false);
const note = ref('');
function reject() { if (note.value) { act('reject', { note: note.value }); rejecting.value = false; note.value = ''; } }
</script>

<template>
    <Head :title="isNew ? 'New purchase order' : o.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :actions="actions" :history="isNew ? null : { type: 'purchase_order', id: o.id }" v-model:tab="tab" :title="isNew ? 'New purchase order' : o.number" :initials="isNew ? '+' : o.vendor.slice(0, 2)" tone="sage" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/orders" class="underline">Purchase orders</Link> / {{ isNew ? 'New' : o.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${o.vendor_id}`" class="underline">{{ o.vendor }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">Ordered {{ o.date }}<template v-if="o.expected"> · due {{ o.expected }}</template></RecordLine>
                <RecordLine :icon="Wallet">{{ money(o.total) }} <span class="text-muted-foreground">incl. VAT</span></RecordLine>
            </template>
            <template v-if="!isNew" #trail><RecordTrail :steps="o.trail" current="order" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="o.status" data-testid="po-status" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="o.status === 'draft' && can('purchasing.orders.create')" size="sm" variant="outline" data-testid="submit-order" @click="act('submit')">Submit</Button>
                    <Button v-if="['approved', 'partially_received', 'received'].includes(o.status) && o.lines.some((l) => Number(l.invoiced) < Number(l.quantity)) && can('purchasing.invoices.create')" size="sm" variant="outline" as-child><Link :href="`/purchasing/invoices/create?order=${o.id}`" data-testid="record-bill">Record bill</Link></Button>
                    <Button v-if="['partially_received', 'received'].includes(o.status) && can('purchasing.returns.create')" size="sm" variant="ghost" as-child><Link :href="`/purchasing/returns/create?order=${o.id}`" data-testid="return-goods">Return goods</Link></Button>
                    <Button v-if="o.can_decide" size="sm" data-testid="approve-order" @click="act('approve')">Approve</Button>
                </div>
            </template>

            <template v-if="isNew || tab === 'details'">
                <RecordSection title="Order">
                    <RecordField v-if="canEdit && vendors" :model-value="form.vendor_id" label="Vendor" type="select" :options="[{ value: '', label: 'Choose a vendor…' }, ...vendors.map((v) => ({ value: String(v.id), label: v.name }))]" :error="form.errors.vendor_id" @update:model-value="pickVendor(String($event))" />
                    <RecordField v-else :model-value="o.vendor" label="Vendor" readonly />
                    <RecordField v-model="form.order_date" label="Order date" type="date" :readonly="!canEdit" :error="form.errors.order_date" />
                    <RecordField v-model="form.expected_date" label="Expected delivery" type="date" :readonly="!canEdit" :error="form.errors.expected_date" />
                    <RecordField v-model="form.payment_term_id" label="Payment terms" type="select" :options="[{ value: '', label: 'Vendor default' }, ...terms.map((t) => ({ value: String(t.id), label: t.name }))]" :readonly="!canEdit" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit && !isNew" class="text-sm text-muted-foreground">Only a draft order can be changed.</p>
                </RecordSection>
                <RecordSection v-if="isNew" title="Items">
                    <p class="text-sm text-muted-foreground">Prices are VAT-exclusive. Double-click an item to change it.</p>
                    <RecordLines v-model="form.lines" :products="products ?? []" price="Price" vat :error="lineErrors" />
                    <RecordTotals :rows="[{ label: 'Subtotal', value: money(draftTotals.sub) }, { label: 'VAT', value: money(draftTotals.tax) }, { label: 'Total', value: money(draftTotals.total) }]" />
                </RecordSection>
                <RecordSection v-else title="Approval">
                    <RecordField :model-value="o.approver ?? 'No approval needed'" label="Approver for this amount" readonly />
                    <RecordField v-if="o.decision_note" :model-value="o.decision_note" label="Decision note" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines' && canEdit" title="Items">
                <p class="text-sm text-muted-foreground">Prices are VAT-exclusive. Double-click an item to change it; edit quantities and prices where they stand.</p>
                <RecordLines v-model="form.lines" :products="products ?? []" price="Price" vat :error="lineErrors" />
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(draftTotals.sub) }, { label: 'VAT', value: money(draftTotals.tax) }, { label: 'Total', value: money(draftTotals.total) }]" />
            </RecordSection>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Ordered</th><th class="py-2 text-right font-medium">Received</th><th class="py-2 text-right font-medium">Invoiced</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">VAT</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, i) in o.lines" :key="i" class="border-t"><td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ num(l.quantity) }} {{ l.unit }}</td><td class="py-2 text-right tabular-nums">{{ num(l.accepted) }}</td><td class="py-2 text-right tabular-nums">{{ num(l.invoiced) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="py-2 text-right tabular-nums">{{ num(l.tax_rate) }}%</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(o.subtotal) }, { label: 'VAT', value: money(o.tax_total) }, { label: 'Total', value: money(o.total) }]" />
            </RecordSection>

            <template v-else>
                <RecordSection title="Goods receipts">
                    <p v-if="!o.receipts.length" class="text-sm text-muted-foreground">Nothing received yet.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="r in o.receipts" :key="r.id" class="flex gap-4"><span class="font-mono">{{ r.number }}</span><span>{{ r.date }}</span><span class="text-muted-foreground">{{ r.note }}</span></li></ul>
                </RecordSection>
                <RecordSection title="Vendor bills">
                    <p v-if="!o.invoices.length" class="text-sm text-muted-foreground">No bill recorded yet.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="i in o.invoices" :key="i.id" class="flex flex-wrap items-center gap-4"><span class="font-mono">{{ i.number }}</span><span>{{ i.date }}</span><span class="tabular-nums">{{ money(i.total) }}</span><span class="text-muted-foreground">balance {{ money(i.balance) }}</span><StatusPill :status="i.status" /></li></ul>
                </RecordSection>
            </template>
        </RecordSheet>

        <Dialog v-model:open="rejecting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ o.number }}</DialogTitle><DialogDescription>Say why, so the buyer can correct it.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="po-reason"><Input id="po-reason" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = false">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
