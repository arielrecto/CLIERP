<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, Store, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLines, { type DocLine } from '@/components/foundation/record/RecordLines.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type Invoice = {
    id: number; invoice_no: string; vendor: string; vendor_id: number; order: { id: number; number: string } | null; date: string; due: string | null; status: string; subtotal: string; vat: string;
    total: string; ewt_rate: string; ewt: string; net: string; paid: string; balance: string; issues: string[]; journal: string | null;
    lines: { line_id: number; sku: string; name: string; quantity: string; unit_price: string; tax_rate: string; amount: string }[]; payments: { number: string; date: string | null; amount: string }[];
    trail: TrailStep[];
};
type BLine = { id: number; sku: string; name: string; unit_price: string; accepted: string; invoiced: string; billable: string };
type Billable = { id: number; number: string; vendor: string; ewt_rate: string | null; lines: BLine[] };
type OrderLine = { id: number; sku: string; name: string; unit: string | null; ordered: string; accepted: string; invoiced: string; price: string; tax_rate: string };
const props = defineProps<{ invoice: Invoice | null; invoiceable?: Billable[]; today?: string; order_id?: string; orderLines?: OrderLine[] }>();
const isNew = computed(() => props.invoice === null);
const BLANK: Invoice = {
    id: 0, invoice_no: '', vendor: '', vendor_id: 0, order: null, date: '', due: null, status: 'on_hold', subtotal: '0', vat: '0', total: '0', ewt_rate: '0', ewt: '0', net: '0', paid: '0',
    balance: '0', issues: [], journal: null, lines: [], payments: [], trail: [],
};
const { can } = usePermissions();
const i = computed(() => props.invoice ?? BLANK);
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const tabs = computed(() => isNew.value ? [] : [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }, { key: 'payments', label: 'Payments' }]);
const tab = ref('details');
// Recording a bill: pick the order, then say what the vendor's invoice bills against it.
const form = useForm({ order_id: '', invoice_no: '', date: props.today ?? '', ewt_rate: '', lines: [] as { line_id: number; quantity: string; unit_price: string }[] });
const order = computed(() => props.invoiceable?.find((o) => String(o.id) === form.order_id));
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
function pick(id: string) {
    form.order_id = id;
    form.ewt_rate = order.value?.ewt_rate ? String(Number(order.value.ewt_rate)) : '';
    form.lines = (order.value?.lines ?? []).map((l) => ({ line_id: l.id, quantity: Number(l.billable) > 0 ? l.billable : '0', unit_price: l.unit_price }));
}
if (props.order_id) pick(props.order_id);
const sub = computed(() => form.lines.reduce((s, l) => s + Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100, 0));
const ewt = computed(() => Math.round(sub.value * Number(form.ewt_rate || 0)) / 100);
form.transform((d) => ({ invoice_no: d.invoice_no, date: d.date, ewt_rate: d.ewt_rate === '' ? null : d.ewt_rate, lines: d.lines }));
const save = () => { if (form.order_id) form.post(`/purchasing/orders/${form.order_id}/invoices`); else form.setError('order_id', 'Choose the purchase order this invoice bills.'); };
const discard = () => router.visit('/purchasing/invoices');
// A held bill edits in place: fix the number, dates, withholding or the billed lines and the match runs again.
const canEdit = computed(() => !isNew.value && i.value.status === 'on_hold' && can('purchasing.invoices.create') && !!props.orderLines?.length);
const editFields = () => ({
    invoice_no: i.value.invoice_no, date: i.value.date, due_date: i.value.due ?? '', ewt_rate: String(Number(i.value.ewt_rate)),
    lines: i.value.lines.map((l) => ({ product_id: String(l.line_id), quantity: String(Number(l.quantity)), unit_price: String(Number(l.unit_price)), tax_rate: String(Number(l.tax_rate)) })) as DocLine[],
});
const edit = useRecordForm(() => i.value.id, editFields);
edit.transform((d) => ({ ...d, due_date: d.due_date || null, ewt_rate: d.ewt_rate === '' ? null : d.ewt_rate, lines: d.lines.filter((l) => l.product_id).map((l) => ({ line_id: Number(l.product_id), quantity: l.quantity, unit_price: l.unit_price })) }));
const pickable = computed(() => (props.orderLines ?? []).map((l) => ({ id: l.id, sku: l.sku, name: l.name, unit: l.unit })));
const rateOf = (lineId: string) => Number(props.orderLines?.find((l) => String(l.id) === lineId)?.tax_rate ?? 0);
const editTotals = computed(() => {
    let sub = 0, vat = 0;
    for (const l of edit.lines) { const a = Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100; sub += a; vat += Math.round(a * rateOf(l.product_id)) / 100; }
    const ewt = Math.round(sub * Number(edit.ewt_rate || 0)) / 100;
    return { sub, vat, total: sub + vat, ewt, net: sub + vat - ewt };
});
const editErrors = computed(() => Object.entries(edit.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
const saveEdit = () => edit.put(`/purchasing/invoices/${i.value.id}`, { preserveScroll: true, onSuccess: () => edit.defaults(editFields()).reset() });
const onSave = () => (isNew.value ? save() : saveEdit());
const onDiscard = () => { if (isNew.value) discard(); else { edit.reset(); edit.clearErrors(); } };
const release = () => router.post(`/purchasing/invoices/${i.value.id}/release`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="isNew ? 'Record vendor invoice' : i.invoice_no" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'purchase_invoice', id: i.id }" v-model:tab="tab" :title="isNew ? 'Record vendor invoice' : i.invoice_no" tone="sage" :tabs="tabs" :creating="isNew" :dirty="edit.isDirty" :processing="form.processing || edit.processing" @save="onSave" @discard="onDiscard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/invoices" class="underline">Purchase invoices</Link> / {{ isNew ? 'New' : i.invoice_no }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${i.vendor_id}`" class="underline">{{ i.vendor }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ i.date }}<template v-if="i.due"> · due {{ i.due }}</template></RecordLine>
                <RecordLine :icon="Wallet">{{ money(i.total) }} · <b>net payable {{ money(i.net) }}</b></RecordLine>
            </template>
            <template v-if="!isNew && i.trail.length" #trail><RecordTrail :steps="i.trail" current="bill" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="i.status === 'posted' ? 'matched' : 'on_hold'" data-testid="bill-status" />
                <Button v-if="i.status === 'on_hold' && can('purchasing.invoices.override')" size="sm" variant="outline" data-testid="release-bill" @click="release">Release</Button>
            </template>

            <template v-if="isNew">
                <RecordSection title="Invoice">
                    <p class="text-sm text-muted-foreground">Pick the order, then enter what the invoice bills. Withholding is taken on the VAT-exclusive amount.</p>
                    <RecordField :model-value="form.order_id" label="Purchase order" type="select" :options="[{ value: '', label: 'Choose an order…' }, ...(invoiceable ?? []).map((o) => ({ value: String(o.id), label: `${o.number} · ${o.vendor}` }))]" :error="form.errors.order_id" @update:model-value="pick(String($event))" />
                    <RecordField v-model="form.invoice_no" label="Vendor's invoice number" :error="form.errors.invoice_no" testid="inv-no" />
                    <RecordField v-model="form.date" label="Invoice date" type="date" :error="form.errors.date" />
                    <RecordField v-model="form.ewt_rate" label="Withholding % (EWT)" type="number" step="0.01" placeholder="0" :error="form.errors.ewt_rate" />
                </RecordSection>
                <RecordSection v-if="order" title="Billed items">
                    <div class="overflow-x-auto"><table class="w-full min-w-[560px] text-sm [&_input]:h-8">
                        <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Accepted</th><th class="py-2 text-right font-medium">Already billed</th><th class="w-28 py-2 pl-3 font-medium">Billed qty</th><th class="w-32 py-2 pl-3 font-medium">Unit price</th></tr></thead>
                        <tbody><tr v-for="(l, k) in form.lines" :key="l.line_id" class="border-t">
                            <td class="py-2"><span class="font-mono">{{ order.lines[k].sku }}</span> {{ order.lines[k].name }}</td>
                            <td class="py-2 text-right tabular-nums">{{ num(order.lines[k].accepted) }}</td>
                            <td class="py-2 text-right tabular-nums">{{ num(order.lines[k].invoiced) }}</td>
                            <td class="py-2 pl-3"><Input v-model="l.quantity" type="number" min="0" step="0.0001" :aria-label="`Billed quantity ${k + 1}`" /></td>
                            <td class="py-2 pl-3"><Input v-model="l.unit_price" type="number" min="0" step="0.0001" :aria-label="`Unit price ${k + 1}`" /></td>
                        </tr></tbody>
                    </table></div>
                    <p v-if="lineErrors" class="text-sm text-destructive" role="alert">{{ lineErrors }}</p>
                    <RecordTotals :rows="[{ label: 'Subtotal', value: money(sub) }, { label: 'Withholding', value: `− ${money(ewt)}` }, { label: 'Before VAT, net of EWT', value: money(sub - ewt) }]" />
                    <p class="text-right text-xs text-muted-foreground">VAT is added from the order's line rates when the bill is recorded.</p>
                </RecordSection>
            </template>

            <template v-else-if="tab === 'details'">
                <RecordSection v-if="i.issues.length" title="Why it is on hold">
                    <ul class="list-disc pl-5 text-sm text-amber-700 dark:text-amber-300"><li v-for="(m, k) in i.issues" :key="k">{{ m }}</li></ul>
                </RecordSection>
                <RecordSection title="Invoice">
                    <RecordField :model-value="i.vendor" label="Vendor" readonly />
                    <RecordField v-if="canEdit" v-model="edit.invoice_no" label="Vendor's invoice number" :error="edit.errors.invoice_no" testid="inv-no" />
                    <RecordField v-model="edit.date" label="Invoice date" type="date" :readonly="!canEdit" :error="edit.errors.date" />
                    <RecordField v-model="edit.due_date" label="Due date" type="date" :readonly="!canEdit" :error="edit.errors.due_date" />
                    <RecordField v-if="canEdit" v-model="edit.ewt_rate" label="Withholding % (EWT)" type="number" step="0.01" :error="edit.errors.ewt_rate" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">A posted bill is in the books; correct it with a return or debit memo.</p>
                    <RecordField v-if="i.journal" :model-value="i.journal" label="Journal entry" readonly />
                </RecordSection>
                <RecordSection v-if="i.order" title="Purchase order"><p class="text-sm">Billed against <Link :href="`/purchasing/orders/${i.order.id}`" class="underline" data-testid="order-link">{{ i.order.number }}</Link>.</p></RecordSection>
                <RecordSection title="Payment">
                    <RecordField :model-value="money(i.paid)" label="Paid" readonly />
                    <RecordField :model-value="money(i.balance)" label="Still owed" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines' && canEdit" title="Items">
                <p class="text-sm text-muted-foreground">Fix what the vendor billed: double-click an item to pick another line of {{ i.order?.number }}, and edit quantities and prices where they stand. Saving checks the match again.</p>
                <RecordLines v-model="edit.lines" :products="pickable" price="Unit price" :error="editErrors" />
                <ul class="grid gap-0.5 text-xs text-muted-foreground" data-testid="order-facts">
                    <li v-for="l in orderLines" :key="l.id"><span class="font-mono">{{ l.sku }}</span> on the order: {{ num(l.ordered) }} ordered, {{ num(l.accepted) }} accepted, {{ num(l.invoiced) }} already billed, at {{ money(l.price) }}</li>
                </ul>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(editTotals.sub) }, { label: 'VAT', value: money(editTotals.vat) }, { label: 'Total', value: money(editTotals.total) }, { label: `Withholding ${Number(edit.ewt_rate || 0)}%`, value: `− ${money(editTotals.ewt)}` }, { label: 'Net payable', value: money(editTotals.net) }]" />
            </RecordSection>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, k) in i.lines" :key="k" class="border-t"><td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ num(l.quantity) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(i.subtotal) }, { label: 'VAT', value: money(i.vat) }, { label: 'Total', value: money(i.total) }, { label: `Withholding ${num(i.ewt_rate)}%`, value: `− ${money(i.ewt)}` }, { label: 'Net payable', value: money(i.net) }]" />
            </RecordSection>

            <RecordSection v-else title="Payments made">
                <p v-if="!i.payments.length" class="text-sm text-muted-foreground">Not paid yet.</p>
                <ul class="grid gap-1 text-sm"><li v-for="(p, k) in i.payments" :key="k" class="flex gap-4"><span class="font-mono">{{ p.number }}</span><span>{{ p.date }}</span><span class="tabular-nums">{{ money(p.amount) }}</span></li></ul>
            </RecordSection>
        </RecordSheet>
    </div>
</template>
