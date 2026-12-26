<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, UserRound, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import type { RecordAction } from '@/components/foundation/record/actions';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import LineEditor from '@/components/sales/LineEditor.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type FormLine = { product_id: string; quantity: string; unit_price: string; unit_id?: string; unit?: string | null };
type Line = { product_id: number; sku: string | null; name: string | null; unit: string | null; unit_id: number | null; quantity: string; free: string; price: string; amount: string; rule: string | null };
type Quote = {
    id: number; number: string; customer: string | null; customer_id: number; date: string; valid_until: string; status: string; subtotal: string; tax: string; total: string; notes: string | null;
    lines: Line[]; order: { id: number; number: string } | null; trail?: TrailStep[];
};
const props = defineProps<{
    quotation: Quote | null; warehouses: { id: number; code: string; name: string; is_default: boolean }[];
    customers?: { id: number; name: string; type: string }[]; products?: { id: number; sku: string; name: string; list_price: string; unit: string | null; unit_id?: number; units?: { id: number; unit: string; factor: string }[] }[]; today?: string; validUntil?: string;
}>();
const isNew = computed(() => props.quotation === null);
const BLANK: Quote = { id: 0, number: '', customer: null, customer_id: 0, date: '', valid_until: props.validUntil ?? '', status: 'draft', subtotal: '0', tax: '0', total: '0', notes: null, lines: [], order: null };
const { can } = usePermissions();
const q = computed(() => props.quotation ?? BLANK);
const money = (v: string | number) => formatMoney(Number(v));
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const canEdit = computed(() => (isNew.value || q.value.status === 'draft') && can('sales.quotations.manage'));
const tabs = computed(() => isNew.value ? [] : [{ key: 'lines', label: 'Items' }, { key: 'details', label: 'Details' }]);
const tab = ref('lines');

// One form holds the header and the item lines, new or saved, so any change brings up Save. A rule-priced line
// stays on the rules (blank price) so a new quantity re-prices it; a typed price stays typed.
const fields = () => ({
    valid_until: q.value.valid_until, notes: q.value.notes ?? '',
    contact_id: isNew.value ? '' : String(q.value.customer_id), quote_date: isNew.value ? (props.today ?? '') : q.value.date,
    lines: isNew.value ? [{ product_id: '', quantity: '', unit_price: '' }] : q.value.lines.map((l) => ({ product_id: String(l.product_id), quantity: String(Number(l.quantity)), unit_price: l.rule ? '' : String(Number(l.price)), unit_id: l.unit_id ? String(l.unit_id) : undefined, unit: l.unit })) as FormLine[],
});
const form = useRecordForm(() => q.value.id, fields);
const subtotal = ref(0);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
form.transform((d) => canEdit.value
    ? { ...d, notes: d.notes || null, lines: d.lines.filter((l) => l.product_id && l.quantity).map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_price: l.unit_price || null, unit_id: l.unit_id ? Number(l.unit_id) : null })) }
    : { valid_until: d.valid_until, notes: d.notes || null });
const save = () => isNew.value
    ? form.post('/sales/quotations')
    : form.put(`/sales/quotations/${q.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/sales/quotations'); return; } form.reset(); form.clearErrors(); };
const act = (a: string) => router.post(`/sales/quotations/${q.value.id}/${a}`, {}, { preserveScroll: true });
const actions = computed<RecordAction[]>(() => [
    { label: 'Customer declined', testid: 'decline-quotation', when: ['draft', 'sent'].includes(q.value.status) && can('sales.quotations.manage'), run: () => act('decline') },
]);

const converting = ref(false);
const warehouse = ref(String(props.warehouses.find((w) => w.is_default)?.id ?? ''));
const convert = () => router.post(`/sales/quotations/${q.value.id}/convert`, { warehouse_id: warehouse.value || null });
</script>

<template>
    <Head :title="isNew ? 'New quotation' : q.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :actions="actions" :history="isNew ? null : { type: 'quotation', id: q.id }" v-model:tab="tab" :title="isNew ? 'New quotation' : q.number" tone="pink" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/quotations" class="underline">Quotations</Link> / {{ isNew ? 'New' : q.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="UserRound"><Link :href="`/contacts/${q.customer_id}`" class="underline">{{ q.customer }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ q.date }} · valid until {{ q.valid_until }}</RecordLine>
                <RecordLine :icon="Wallet">{{ money(q.total) }} <span class="text-muted-foreground">incl. VAT</span></RecordLine>
            </template>
            <template v-if="!isNew && q.trail" #trail><RecordTrail :steps="q.trail" current="quotation" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="q.status" />
                <div v-if="can('sales.quotations.manage')" class="flex flex-wrap justify-end gap-2">
                    <Button v-if="q.status === 'draft'" size="sm" data-testid="send-quotation" @click="act('send')">Mark as sent</Button>
                    <Button v-if="q.status === 'sent'" size="sm" data-testid="accept-quotation" @click="act('accept')">Customer accepted</Button>
                    <Button v-if="q.status === 'accepted' && can('sales.orders.create')" size="sm" data-testid="convert-quotation" @click="converting = true">Convert to order</Button>
                </div>
            </template>

            <template v-if="isNew || tab === 'details'">
                <RecordSection title="Quotation">
                    <RecordField v-if="canEdit && customers" v-model="form.contact_id" label="Customer" type="select" :options="[{ value: '', label: 'Choose a customer…' }, ...(customers ?? []).map((c) => ({ value: String(c.id), label: c.name }))]" :error="form.errors.contact_id" />
                    <RecordField v-else :model-value="q.customer ?? ''" label="Customer" readonly />
                    <RecordField v-if="canEdit" v-model="form.quote_date" label="Date" type="date" :error="form.errors.quote_date" />
                    <RecordField v-else :model-value="q.date" label="Date" readonly />
                    <RecordField v-model="form.valid_until" label="Valid until" type="date" :readonly="!canEdit" :error="form.errors.valid_until" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft quotation can be changed.</p>
                </RecordSection>
                <RecordSection v-if="q.order" title="Sales order">
                    <p class="text-sm">Became <Link :href="`/sales/orders/${q.order.id}`" class="underline" data-testid="order-link">{{ q.order.number }}</Link>.</p>
                </RecordSection>
                <RecordSection v-if="isNew" title="Items">
                    <p class="text-sm text-muted-foreground">Leave a price blank to use the price rules. Type one to override them.</p>
                    <LineEditor v-model="form.lines" v-model:subtotal="subtotal" :products="products ?? []" :customer-id="form.contact_id" :error="lineErrors" />
                    <RecordTotals :rows="[{ label: 'Subtotal before VAT', value: money(subtotal) }]" />
                    <p class="text-right text-xs text-muted-foreground">VAT is added per item when the quotation is saved.</p>
                </RecordSection>
            </template>

            <RecordSection v-else-if="canEdit && products" title="Items">
                <p class="text-sm text-muted-foreground">Double-click an item to change it. Leave a price blank to use the price rules; type one to override them.</p>
                <LineEditor v-model="form.lines" v-model:subtotal="subtotal" :products="products" :customer-id="form.contact_id" :error="lineErrors" />
                <RecordTotals v-if="form.isDirty" :rows="[{ label: 'Subtotal before VAT', value: money(subtotal) }]" />
                <RecordTotals v-else :rows="[{ label: 'Subtotal', value: money(q.subtotal) }, { label: 'VAT', value: money(q.tax) }, { label: 'Total', value: money(q.total) }]" />
            </RecordSection>

            <RecordSection v-else title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[520px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, i) in q.lines" :key="i" class="border-t"><td class="py-2">{{ l.name }}<span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></td><td class="py-2 text-right tabular-nums">{{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span></td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
                <RecordTotals :rows="[{ label: 'Subtotal', value: money(q.subtotal) }, { label: 'VAT', value: money(q.tax) }, { label: 'Total', value: money(q.total) }]" />
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.document" class="mt-3 text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="converting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Convert {{ q.number }}</DialogTitle><DialogDescription>Choose where the goods will leave from. The order starts as a draft; approving it sets the stock aside.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="convert">
                    <FormField v-if="warehouses.length" label="From warehouse" for="q-wh"><NativeSelect id="q-wh" v-model="warehouse" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="converting = false">Cancel</Button><Button type="submit" data-testid="confirm-convert">Create order</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
