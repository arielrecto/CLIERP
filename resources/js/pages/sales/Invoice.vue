<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, UserRound, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLines, { type DocLine } from '@/components/foundation/record/RecordLines.vue';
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
import { formatMoney } from '@/lib/format';

type Line = { id: number; order_line_id: number | null; name: string; quantity: string; credited: string; price: string; amount: string };
type Invoice = {
    id: number; number: string; customer: string | null; customer_id: number; order: { id: number; number: string } | null; date: string; due: string; status: string; subtotal: string; tax: string;
    total: string; paid: string; credited: string; balance: string; notes: string | null; journal: string | null; overdue: boolean; lines: Line[];
    credit_notes: { id: number; number: string; date: string; reason: string; total: string }[]; payments: { number: string; date: string | null; amount: string }[];
    trail?: TrailStep[];
};
type Billable = { id: number; number: string; customer: string | null; lines: { sku: string; name: string; quantity: string; price: string; tax_rate: string }[] };
type OrderLine = { id: number; sku: string; name: string; unit: string | null; open: string; price: string; tax_rate: string };
const props = defineProps<{ invoice: Invoice | null; today: string; orders?: Billable[]; order_id?: string; orderLines?: OrderLine[] }>();
const isNew = computed(() => props.invoice === null);
const BLANK: Invoice = {
    id: 0, number: '', customer: null, customer_id: 0, order: null, date: '', due: '', status: 'draft', subtotal: '0', tax: '0', total: '0', paid: '0', credited: '0', balance: '0',
    notes: null, journal: null, overdue: false, lines: [], credit_notes: [], payments: [],
};
const { can } = usePermissions();
const i = computed(() => props.invoice ?? BLANK);
const money = (v: string | number) => formatMoney(Number(v));
const canEdit = computed(() => i.value.status === 'draft' && can('sales.invoices.create'));
// A draft's lines edit in place, picked from its own order and capped at what is delivered and not yet billed.
const canEditLines = computed(() => canEdit.value && !!props.orderLines?.length);
const shown = computed(() => (i.value.status === 'posted' && Number(i.value.balance) <= 0 ? 'paid' : i.value.status));
const tabs = computed(() => isNew.value ? [] : [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }, { key: 'payments', label: 'Payments & credits' }]);
const tab = ref('details');

const fields = () => ({
    invoice_date: i.value.date, due_date: i.value.due, notes: i.value.notes ?? '',
    lines: i.value.lines.map((l) => ({ product_id: String(l.order_line_id ?? ''), quantity: String(Number(l.quantity)), unit_price: String(Number(l.price)), tax_rate: '0' })) as DocLine[],
});
const form = useRecordForm(() => i.value.id, fields);
const pickable = computed(() => (props.orderLines ?? []).map((l) => ({ id: l.id, sku: l.sku, name: l.name, unit: l.unit })));
const rateOf = (id: string) => Number(props.orderLines?.find((l) => String(l.id) === id)?.tax_rate ?? 0);
const editTotals = computed(() => {
    let sub = 0, tax = 0;
    for (const l of form.lines) { const a = Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100; sub += a; tax += Math.round(a * rateOf(l.product_id)) / 100; }
    return { sub, tax, total: sub + tax };
});
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
const save = () => form.transform((d) => ({
    invoice_date: d.invoice_date, due_date: d.due_date, notes: d.notes || null,
    ...(canEditLines.value ? { lines: d.lines.filter((l) => l.product_id).map((l) => ({ order_line_id: Number(l.product_id), quantity: l.quantity, unit_price: l.unit_price })) } : {}),
})).put(`/sales/invoices/${i.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
// Invoicing an order: the invoice bills exactly the delivered goods not yet invoiced, so only the order and date are asked.
const newForm = useForm({ sales_order_id: props.order_id ?? '', invoice_date: props.today });
const picked = computed(() => props.orders?.find((o) => String(o.id) === newForm.sales_order_id));
const preview = computed(() => {
    let sub = 0, tax = 0;
    for (const l of picked.value?.lines ?? []) { const a = Math.round(Number(l.quantity) * Number(l.price) * 100) / 100; sub += a; tax += Math.round(a * Number(l.tax_rate)) / 100; }
    return { sub, tax, total: sub + tax };
});
const create = () => newForm.post('/sales/invoices');
const post = () => router.post(`/sales/invoices/${i.value.id}/post`, {}, { preserveScroll: true });

const crediting = ref(false);
const credit = useForm({ note_date: props.today, reason: '', lines: [] as { invoice_line_id: number; quantity: string }[] });
const startCredit = () => { credit.reset(); credit.lines = i.value.lines.map((l) => ({ invoice_line_id: l.id, quantity: '' })); crediting.value = true; };
const left = (l: Line) => Number(l.quantity) - Number(l.credited);
const saveCredit = () => credit.transform((d) => ({ ...d, lines: d.lines.filter((l) => l.quantity) })).post(`/sales/invoices/${i.value.id}/credit`, { preserveScroll: true, onSuccess: () => { crediting.value = false; } });
</script>

<template>
    <Head :title="isNew ? 'Invoice an order' : i.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'sales_invoice', id: i.id }" v-model:tab="tab" :title="isNew ? 'Invoice an order' : i.number" tone="pink" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="isNew ? newForm.processing : form.processing" @save="isNew ? create() : save()" @discard="isNew ? router.visit('/sales/invoices') : discard()">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/invoices" class="underline">Sales invoices</Link> / {{ isNew ? 'New' : i.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="UserRound"><Link :href="`/contacts/${i.customer_id}`" class="underline">{{ i.customer }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ i.date }} · due {{ i.due }}<span v-if="i.overdue" class="text-destructive"> · overdue</span></RecordLine>
                <RecordLine :icon="Wallet">{{ money(i.total) }}<template v-if="i.status === 'posted'"> · <b>owing {{ money(i.balance) }}</b></template></RecordLine>
            </template>
            <template v-if="!isNew && i.trail?.length" #trail><RecordTrail :steps="i.trail" current="invoice" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="shown" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="i.status === 'draft' && can('sales.invoices.post')" size="sm" data-testid="post-invoice" @click="post">Post</Button>
                    <Button v-if="i.status === 'posted' && Number(i.balance) > 0 && can('sales.credit_notes.create')" size="sm" variant="outline" data-testid="credit-invoice" @click="startCredit">Issue credit note</Button>
                </div>
            </template>

            <template v-if="isNew">
                <RecordSection title="Invoice">
                    <p class="text-sm text-muted-foreground">Only orders with delivered goods not yet invoiced are listed. The invoice covers exactly those goods and starts as a draft.</p>
                    <RecordField v-model="newForm.sales_order_id" label="Sales order" type="select" :options="[{ value: '', label: 'Choose an order…' }, ...(orders ?? []).map((o) => ({ value: String(o.id), label: `${o.number} · ${o.customer ?? ''}` }))]" :error="newForm.errors.sales_order_id" />
                    <RecordField v-model="newForm.invoice_date" label="Invoice date" type="date" :error="newForm.errors.invoice_date" />
                    <p v-if="orders && !orders.length" class="text-sm text-muted-foreground">Nothing to invoice: no delivered goods are waiting.</p>
                </RecordSection>
                <RecordSection v-if="picked" title="What will be billed">
                    <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-sm">
                        <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                        <tbody><tr v-for="(l, k) in picked.lines" :key="k" class="border-t"><td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ Number(l.quantity) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(Number(l.quantity) * Number(l.price)) }}</td></tr></tbody>
                    </table></div>
                    <RecordTotals :rows="[{ label: 'Subtotal', value: money(preview.sub) }, { label: 'VAT', value: money(preview.tax) }, { label: 'Total', value: money(preview.total) }]" />
                </RecordSection>
            </template>

            <template v-else-if="tab === 'details'">
                <RecordSection title="Invoice">
                    <RecordField :model-value="i.customer ?? ''" label="Customer" readonly />
                    <RecordField v-model="form.invoice_date" label="Invoice date" type="date" :readonly="!canEdit" :error="form.errors.invoice_date" />
                    <RecordField v-model="form.due_date" label="Due date" type="date" :readonly="!canEdit" :error="form.errors.due_date" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft invoice can be changed.</p>
                </RecordSection>
                <RecordSection v-if="i.order" title="Sales order"><p class="text-sm">Made from <Link :href="`/sales/orders/${i.order.id}`" class="underline" data-testid="order-link">{{ i.order.number }}</Link>.</p></RecordSection>
                <RecordSection v-if="i.status === 'posted'" title="Payment">
                    <template v-if="i.status === 'posted'">
                        <RecordField :model-value="money(i.paid)" label="Paid" readonly />
                        <RecordField :model-value="money(i.credited)" label="Credited" readonly />
                        <RecordField :model-value="money(i.balance)" label="Owing" readonly />
                        <RecordField v-if="i.journal" :model-value="i.journal" label="Journal entry" readonly />
                    </template>
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines' && canEditLines" title="Items">
                <p class="text-sm text-muted-foreground">Double-click an item to pick another line of {{ i.order?.number }}; edit quantities and prices where they stand. A line bills no more than was delivered and not yet invoiced.</p>
                <RecordLines v-model="form.lines" :products="pickable" price="Unit price" :error="lineErrors" />
                <ul class="grid gap-0.5 text-xs text-muted-foreground" data-testid="order-facts">
                    <li v-for="l in orderLines" :key="l.id"><span class="font-mono">{{ l.sku }}</span>: up to {{ Number(l.open) }} {{ l.unit }} can be billed here, ordered at {{ money(l.price) }}</li>
                </ul>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(editTotals.sub) }, { label: 'VAT', value: money(editTotals.tax) }, { label: 'Total', value: money(editTotals.total) }]" />
            </RecordSection>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[480px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Credited</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="l in i.lines" :key="l.id" class="border-t"><td class="py-2">{{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ Number(l.quantity) }}</td><td class="py-2 text-right tabular-nums">{{ Number(l.credited) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(i.subtotal) }, { label: 'VAT', value: money(i.tax) }, { label: 'Total', value: money(i.total) }]" />
            </RecordSection>

            <template v-else>
                <RecordSection title="Payments received">
                    <p v-if="!i.payments.length" class="text-sm text-muted-foreground">No payment yet.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="(p, k) in i.payments" :key="k" class="flex gap-4"><span class="font-mono">{{ p.number }}</span><span>{{ p.date }}</span><span class="tabular-nums">{{ money(p.amount) }}</span></li></ul>
                </RecordSection>
                <RecordSection title="Credit notes">
                    <p v-if="!i.credit_notes.length" class="text-sm text-muted-foreground">No credit note issued.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="n in i.credit_notes" :key="n.id" class="flex gap-4"><span class="font-mono">{{ n.number }}</span><span>{{ n.date }}</span><span class="tabular-nums">{{ money(n.total) }}</span><span class="text-muted-foreground">{{ n.reason }}</span></li></ul>
                </RecordSection>
            </template>
        </RecordSheet>
        <p v-if="$page.props.errors?.document" class="mt-3 text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="crediting">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader><DialogTitle>Credit note for {{ i.number }}</DialogTitle><DialogDescription>Enter the quantity being taken back or allowed on each line. The customer owes {{ money(i.balance) }}.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveCredit">
                    <div v-for="(l, idx) in i.lines" :key="l.id" class="grid grid-cols-[1fr_7rem] items-center gap-3 text-sm">
                        <label :for="`c-${l.id}`">{{ l.name }} <span class="text-muted-foreground">(up to {{ left(l) }})</span></label>
                        <Input :id="`c-${l.id}`" v-model="credit.lines[idx].quantity" type="number" step="any" min="0" :max="left(l)" />
                    </div>
                    <FormField label="Reason" for="c-reason" :error="credit.errors.reason"><Input id="c-reason" v-model="credit.reason" required /></FormField>
                    <FormField label="Date" for="c-date"><Input id="c-date" v-model="credit.note_date" type="date" required /></FormField>
                    <p v-if="credit.errors.lines" class="text-sm text-destructive" role="alert">{{ credit.errors.lines }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="crediting = false">Cancel</Button><Button type="submit" :disabled="credit.processing" data-testid="save-credit">Create credit note</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
