<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, ClipboardList, FileText, Store } from '@lucide/vue';
import { computed, ref } from 'vue';
import SearchMultiSelect from '@/components/foundation/SearchMultiSelect.vue';
import RecordLines, { type DocLine, type LineProduct } from '@/components/foundation/record/RecordLines.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import type { RecordAction } from '@/components/foundation/record/actions';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type Quote = { id: number; vendor: string | null; vendor_id: number; status: string; lead_time_days: number | null; tax_rate: string; payment_term_id: number | null; notes: string | null; total: string | null; lowest: boolean; prices: Record<string, string> };
type Rfq = {
    id: number; number: string; status: string; reply_by: string; notes: string | null; requisition: { id: number; number: string } | null; order: { id: number; number: string } | null;
    lines: { id: number; product_id: number; sku: string | null; name: string | null; quantity: string; unit_id: number | null; unit: string | null; unit_price: string | null; tax_rate: string | null; amount: string | null; tax: string | null }[];
    priced_by: string | null; quotations: Quote[]; trail: TrailStep[];
};
const props = defineProps<{
    rfq: Rfq | null;
    vendors?: { id: number; name: string }[]; products?: LineProduct[];
    requisitions?: { id: number; number: string; department: string; lines: { product_id: number; quantity: string; unit_id: number | null }[] }[]; today?: string; prefill?: { product_id: number; quantity: string }[];
}>();
const isNew = computed(() => props.rfq === null);
const BLANK: Rfq = { id: 0, number: '', status: 'open', reply_by: '', notes: null, requisition: null, order: null, lines: [], priced_by: null, quotations: [], trail: [] };
const { can } = usePermissions();
const r = computed(() => props.rfq ?? BLANK);
const manage = computed(() => can('purchasing.rfqs.manage'));
const canEdit = computed(() => (isNew.value || r.value.status === 'open') && manage.value);
// Items first, then the vendors' quotations, details last.
// A vendor has quoted once it has given prices (the server sends a total only then).
const quoted = computed(() => r.value.quotations.filter((q) => q.total !== null));
const tabs = computed(() => isNew.value ? [] : [{ key: 'lines', label: 'Items' }, { key: 'quotes', label: `Quotations (${quoted.value.length}/${r.value.quotations.length})` }, { key: 'details', label: 'Details' }]);
const tab = ref('lines');
const qty = (n: string) => Number(n).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const sums = computed(() => {
    const sub = r.value.lines.reduce((t, l) => t + Number(l.amount ?? 0), 0);
    const tax = r.value.lines.reduce((t, l) => t + Number(l.tax ?? 0), 0);
    return { sub, tax, total: sub + tax };
});

const blankLine = (): DocLine => ({ product_id: '', quantity: '', unit_price: '', tax_rate: '12' });
const startLines = (): DocLine[] => {
    if (!isNew.value) return r.value.lines.map((l) => ({ ...blankLine(), product_id: String(l.product_id), quantity: String(Number(l.quantity)), unit_id: l.unit_id ? String(l.unit_id) : undefined, unit: l.unit }));
    return props.prefill?.length ? props.prefill.map((l) => ({ ...blankLine(), product_id: String(l.product_id), quantity: l.quantity })) : [blankLine()];
};
// One form holds the header, the invited vendors and the items, new or saved, so any change brings up Save.
const fields = () => ({ requisition_id: '', reply_by: r.value.reply_by, notes: r.value.notes ?? '', vendor_ids: r.value.quotations.map((q) => q.vendor_id), lines: startLines() });
const form = useRecordForm(() => r.value.id, fields);
// The items can change until the first vendor quotes: their prices are tied to the lines.
const anyQuoted = computed(() => quoted.value.length > 0);
const canEditItems = computed(() => canEdit.value && !anyQuoted.value);
const pickedRequisition = computed(() => props.requisitions?.find((p) => String(p.id) === form.requisition_id));
// Linking a requisition is optional; picking one copies its items in, and they stay editable.
function pickRequisition(id: string) {
    form.requisition_id = id;
    const pr = props.requisitions?.find((p) => String(p.id) === id);
    if (pr) form.lines = pr.lines.map((l) => ({ ...blankLine(), product_id: String(l.product_id), quantity: String(Number(l.quantity)), unit_id: l.unit_id ? String(l.unit_id) : undefined }));
}
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
const sentLines = (d: { lines: DocLine[] }) => d.lines.filter((l) => l.product_id).map((l) => ({ product_id: Number(l.product_id), quantity: l.quantity, unit_id: l.unit_id ? Number(l.unit_id) : null }));
form.transform((d) => isNew.value
    ? { ...d, requisition_id: d.requisition_id || null, notes: d.notes || null, lines: sentLines(d) }
    : { reply_by: d.reply_by, notes: d.notes || null, vendor_ids: d.vendor_ids, ...(canEditItems.value ? { lines: sentLines(d) } : {}) });
const save = () => isNew.value
    ? form.post('/purchasing/rfqs')
    : form.put(`/purchasing/rfqs/${r.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/purchasing/rfqs'); return; } form.reset(); form.clearErrors(); };
const closeRfq = () => router.post(`/purchasing/rfqs/${r.value.id}/close`, {}, { preserveScroll: true });
const actions = computed<RecordAction[]>(() => [
    { label: 'Close without award', testid: 'close-rfq', when: canEdit.value, confirm: `${r.value.number} stops taking quotations and no order is made.`, run: closeRfq },
]);
const award = (q: Quote) => router.post(`/purchasing/rfqs/${r.value.id}/quotations/${q.id}/award`, {}, { preserveScroll: true });

</script>

<template>
    <Head :title="isNew ? 'New request for quotation' : r.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :actions="actions" :history="isNew ? null : { type: 'rfq', id: r.id }" v-model:tab="tab" :title="isNew ? 'New request for quotation' : r.number" :initials="isNew ? '+' : 'RF'" tone="sage" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/rfqs" class="underline">RFQs</Link> / {{ isNew ? 'New' : r.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="CalendarDays">Reply by {{ r.reply_by }}</RecordLine>
                <RecordLine :icon="Store">{{ r.quotations.length }} vendor{{ r.quotations.length === 1 ? '' : 's' }} invited · {{ quoted.length }} quoted</RecordLine>
                <RecordLine :icon="ClipboardList">{{ r.lines.length }} item{{ r.lines.length === 1 ? '' : 's' }}<template v-if="r.requisition"> · from <Link :href="`/purchasing/requisitions/${r.requisition.id}`" class="underline">{{ r.requisition.number }}</Link></template></RecordLine>
                <RecordLine v-if="r.order" :icon="FileText">Awarded to <Link :href="`/purchasing/orders/${r.order.id}`" class="underline" data-testid="order-link">{{ r.order.number }}</Link></RecordLine>
            </template>
            <template v-if="!isNew" #trail><RecordTrail :steps="r.trail" current="rfq" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="r.status" />
            </template>

            <template v-if="isNew">
                <RecordSection title="Request">
                    <RecordField label="Invite vendors" :error="form.errors.vendor_ids" hint="Each vendor you invite gets a line to record their quotation.">
                        <template #default="{ id }">
                            <SearchMultiSelect :id="id" v-model="form.vendor_ids" :options="(vendors ?? []).map((v) => ({ value: v.id, label: v.name }))" placeholder="Search vendors…" empty="No vendor matches." testid="invite-search" />
                        </template>
                    </RecordField>
                    <RecordField :model-value="form.requisition_id" label="From requisition" type="select" hint="Optional. Picking an approved requisition copies its items below." :options="[{ value: '', label: 'None' }, ...(requisitions ?? []).map((p) => ({ value: String(p.id), label: `${p.number} · ${p.department}` }))]" :error="form.errors.requisition_id" @update:model-value="pickRequisition(String($event))" />
                    <RecordField v-model="form.reply_by" label="Reply by" type="date" :error="form.errors.reply_by" />
                    <RecordField v-model="form.notes" label="Notes" :error="form.errors.notes" />
                </RecordSection>
                <RecordSection title="Items">
                    <p class="text-sm text-muted-foreground">{{ pickedRequisition ? `Copied from ${pickedRequisition.number}. Change them if the request differs.` : 'What the vendors should quote on. They give the prices.' }}</p>
                    <RecordLines v-model="form.lines" :products="products ?? []" :error="lineErrors" />
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'quotes'" title="Vendor quotations" data-testid="quotations">
                <p class="text-sm text-muted-foreground">Open a vendor to record or change their prices. Lowest price is not always the pick: lead time and VAT count too.</p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Vendor</th><th class="p-2 text-right font-medium">Total (before VAT)</th><th class="p-2 font-medium">Lead time</th><th class="p-2 font-medium">VAT</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                        <tbody>
                            <tr v-for="q in r.quotations" :key="q.id" class="border-b last:border-0" :class="q.lowest ? 'bg-primary/5' : ''" :data-testid="`quote-${q.vendor}`">
                                <td class="p-2 font-medium"><Link :href="`/purchasing/rfqs/${r.id}/quotations/${q.id}`" class="underline-offset-2 hover:underline" :data-testid="`open-${q.vendor}`">{{ q.vendor }}</Link><span v-if="q.lowest" class="ml-2 rounded-full bg-primary/15 px-2 py-0.5 text-xs text-primary">Lowest</span></td>
                                <td class="p-2 text-right tabular-nums">{{ q.total ? formatMoney(Number(q.total)) : '—' }}</td>
                                <td class="p-2">{{ q.lead_time_days != null ? `${q.lead_time_days} days` : '—' }}</td>
                                <td class="p-2">{{ q.total === null ? '—' : `${Number(q.tax_rate)}%` }}</td>
                                <td class="p-2"><StatusPill :status="q.status" /></td>
                                <td class="p-2"><div class="flex justify-end gap-2">
                                    <Button v-if="canEdit && q.status === 'received' && can('purchasing.orders.create')" size="sm" :data-testid="`award-${q.vendor}`" title="Approve this quotation: it becomes a draft purchase order" @click="award(q)">Approve → PO</Button>
                                </div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </RecordSection>

            <template v-else-if="tab === 'details'">
                <RecordSection title="Request">
                    <RecordField v-if="canEdit && vendors" label="Vendors invited" :error="form.errors.vendor_ids">
                        <template #default="{ id }"><SearchMultiSelect :id="id" v-model="form.vendor_ids" :options="vendors.map((v) => ({ value: v.id, label: v.name }))" placeholder="Search vendors…" testid="invite-search" /></template>
                    </RecordField>
                    <RecordField v-else :model-value="r.quotations.map((q) => q.vendor).join(', ')" label="Vendors invited" readonly />
                    <RecordField label="From requisition">
                        <Link v-if="r.requisition" :href="`/purchasing/requisitions/${r.requisition.id}`" class="block py-0.5 text-sm underline" data-testid="requisition-link">{{ r.requisition.number }}</Link>
                        <span v-else class="block py-0.5 text-sm">—</span>
                    </RecordField>
                    <RecordField v-model="form.reply_by" label="Reply by" type="date" :readonly="!canEdit" :error="form.errors.reply_by" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only an open RFQ can be changed.</p>
                </RecordSection>
                <RecordSection v-if="r.order" title="Purchase order"><p class="text-sm">Awarded as <Link :href="`/purchasing/orders/${r.order.id}`" class="underline">{{ r.order.number }}</Link>.</p></RecordSection>
            </template>

            <RecordSection v-else-if="canEditItems" title="Items">
                <p class="text-sm text-muted-foreground">Double-click an item to change it; edit quantities where they stand. Once a vendor quotes, the items are fixed.</p>
                <RecordLines v-model="form.lines" :products="products ?? []" :error="lineErrors" />
            </RecordSection>

            <RecordSection v-else title="Items">
                <p class="text-sm text-muted-foreground" data-testid="priced-by">{{ r.priced_by ? `Prices from ${r.priced_by}'s quotation, before VAT.` : 'Prices show once a vendor quotes.' }}</p>
                <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-sm" data-testid="rfq-items">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 pl-3 font-medium">Unit</th><th class="py-2 text-right font-medium">Tax</th><th class="py-2 text-right font-medium">Unit price</th><th class="py-2 text-right font-medium">Total</th></tr></thead>
                    <tbody><tr v-for="l in r.lines" :key="l.id" class="border-t">
                        <td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td>
                        <td class="py-2 text-right tabular-nums">{{ qty(l.quantity) }}</td>
                        <td class="py-2 pl-3">{{ l.unit ?? '—' }}</td>
                        <td class="py-2 text-right tabular-nums">{{ l.tax_rate !== null ? `${Number(l.tax_rate)}%` : '—' }}</td>
                        <td class="py-2 text-right tabular-nums">{{ l.unit_price !== null ? formatMoney(Number(l.unit_price)) : '—' }}</td>
                        <td class="py-2 text-right tabular-nums">{{ l.amount !== null ? formatMoney(Number(l.amount)) : '—' }}</td>
                    </tr></tbody>
                </table></div>
                <RecordTotals v-if="r.priced_by" :rows="[{ label: 'Subtotal', value: formatMoney(sums.sub) }, { label: 'VAT', value: formatMoney(sums.tax) }, { label: 'Total', value: formatMoney(sums.total) }]" />
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.award || $page.props.errors?.close || $page.props.errors?.status" class="mt-3 text-sm text-destructive" role="alert">{{ $page.props.errors.award ?? $page.props.errors.close ?? $page.props.errors.status }}</p>

    </div>
</template>
