<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { FileQuestion, Truck, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type Line = { id: number; sku: string | null; name: string | null; quantity: string; unit: string | null; unit_price: string | null };
const props = defineProps<{
    rfq: { id: number; number: string; status: string; reply_by: string; trail: TrailStep[] };
    quotation: { id: number; vendor: string | null; vendor_id: number; status: string; lead_time_days: number | null; tax_rate: string; payment_term_id: number | null; notes: string | null; lowest: boolean; lines: Line[] };
    terms: { id: number; name: string }[];
}>();
const { can } = usePermissions();
const q = computed(() => props.quotation);
const invited = computed(() => q.value.status === 'invited');
// Prices are taken while the RFQ is open; once it is awarded or closed the quotation is a record.
const canEdit = computed(() => props.rfq.status === 'open' && can('purchasing.rfqs.manage'));
const canApprove = computed(() => canEdit.value && q.value.status === 'received' && can('purchasing.orders.create'));
const tabs = [{ key: 'lines', label: 'Items' }, { key: 'details', label: 'Details' }];
const tab = ref('lines');

const fields = () => ({
    prices: Object.fromEntries(q.value.lines.map((l) => [l.id, l.unit_price === null ? '' : String(Number(l.unit_price))])) as Record<string, string>,
    lead_time_days: q.value.lead_time_days?.toString() ?? '', payment_term_id: q.value.payment_term_id?.toString() ?? '',
    tax_rate: invited.value ? '12' : String(Number(q.value.tax_rate)), notes: q.value.notes ?? '',
});
const form = useRecordForm(() => q.value.id, fields);
form.transform((d) => ({ ...d, lead_time_days: d.lead_time_days || null, payment_term_id: d.payment_term_id || null, notes: d.notes || null }));
const save = () => form.post(`/purchasing/rfqs/${props.rfq.id}/quotations/${q.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const approve = () => router.post(`/purchasing/rfqs/${props.rfq.id}/quotations/${q.value.id}/award`);

const amount = (l: Line) => Number(l.quantity) * Number(form.prices[l.id] || 0);
const sums = computed(() => {
    const sub = q.value.lines.reduce((t, l) => t + Math.round(amount(l) * 100) / 100, 0);
    const tax = Math.round(sub * Number(form.tax_rate || 0)) / 100;
    return { sub, tax, total: sub + tax };
});
const title = computed(() => `Quotation from ${q.value.vendor ?? 'vendor'}`);
</script>

<template>
    <Head :title="title" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="title" :history="{ type: 'rfq', id: rfq.id }" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/rfqs" class="underline">RFQs</Link> / <Link :href="`/purchasing/rfqs/${rfq.id}`" class="underline" data-testid="rfq-link">{{ rfq.number }}</Link> / {{ q.vendor }}</p></template>
            <template #trail><RecordTrail :steps="rfq.trail" current="rfq" /></template>
            <template #lines>
                <RecordLine :icon="FileQuestion">For <Link :href="`/purchasing/rfqs/${rfq.id}`" class="underline">{{ rfq.number }}</Link> · reply by {{ rfq.reply_by }}</RecordLine>
                <RecordLine :icon="Truck">{{ q.lead_time_days != null ? `Delivers in ${q.lead_time_days} days` : 'Lead time not given' }}</RecordLine>
                <RecordLine :icon="Wallet">{{ invited ? 'No prices yet' : `${formatMoney(sums.total)} incl. VAT` }}<span v-if="q.lowest" class="ml-2 rounded-full bg-primary/15 px-2 py-0.5 text-xs text-primary">Lowest</span></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="q.status" />
                <Button v-if="canApprove" size="sm" :disabled="form.isDirty" :title="form.isDirty ? 'Save the changes first' : 'This quotation becomes a draft purchase order'" data-testid="approve-quotation" @click="approve">Approve → PO</Button>
            </template>

            <RecordSection v-if="tab === 'lines'" title="Prices">
                <p class="text-sm text-muted-foreground">A price per unit for every item, before VAT.</p>
                <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-sm" data-testid="quote-lines">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 pl-3 font-medium">Unit</th><th class="py-2 text-right font-medium">Tax</th><th class="py-2 text-right font-medium">Unit price</th><th class="py-2 text-right font-medium">Total</th></tr></thead>
                    <tbody><tr v-for="l in q.lines" :key="l.id" class="border-t">
                        <td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td>
                        <td class="py-2 text-right tabular-nums">{{ Number(l.quantity).toLocaleString('en-PH', { maximumFractionDigits: 4 }) }}</td>
                        <td class="py-2 pl-3">{{ l.unit ?? '—' }}</td>
                        <td class="py-2 text-right tabular-nums">{{ Number(form.tax_rate || 0) }}%</td>
                        <td class="py-2 text-right">
                            <input v-if="canEdit" v-model="form.prices[l.id]" type="number" min="0" step="0.0001" :aria-label="`Unit price for ${l.name}`" class="ml-auto h-8 w-32 rounded-md border bg-transparent px-2 text-right tabular-nums outline-none focus:border-primary" :data-testid="`price-${l.id}`">
                            <span v-else class="tabular-nums">{{ l.unit_price !== null ? formatMoney(Number(l.unit_price)) : '—' }}</span>
                        </td>
                        <td class="py-2 text-right tabular-nums">{{ form.prices[l.id] ? formatMoney(amount(l)) : '—' }}</td>
                    </tr></tbody>
                </table></div>
                <p v-if="form.errors.prices" class="text-sm text-destructive" role="alert">{{ form.errors.prices }}</p>
                <RecordTotals :rows="[{ label: 'Subtotal', value: formatMoney(sums.sub) }, { label: `VAT (${Number(form.tax_rate || 0)}%)`, value: formatMoney(sums.tax) }, { label: 'Total', value: formatMoney(sums.total) }]" />
            </RecordSection>

            <RecordSection v-else title="Offer">
                <RecordField label="Vendor"><Link :href="`/contacts/${q.vendor_id}`" class="block py-0.5 text-sm underline">{{ q.vendor }}</Link></RecordField>
                <RecordField v-model="form.lead_time_days" label="Lead time (days)" type="number" step="1" :readonly="!canEdit" :error="form.errors.lead_time_days" testid="q-lead" />
                <RecordField v-model="form.tax_rate" label="VAT %" type="number" step="0.01" :readonly="!canEdit" :error="form.errors.tax_rate" testid="q-vat" />
                <RecordField v-model="form.payment_term_id" label="Payment terms" type="select" :options="[{ value: '', label: '—' }, ...terms.map((t) => ({ value: String(t.id), label: t.name }))]" :readonly="!canEdit" :error="form.errors.payment_term_id" />
                <RecordField v-model="form.notes" label="Notes" type="textarea" :readonly="!canEdit" :error="form.errors.notes" />
                <p v-if="!canEdit" class="text-sm text-muted-foreground">Prices can change only while the RFQ is open.</p>
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.award" class="mt-3 text-sm text-destructive" role="alert">{{ $page.props.errors.award }}</p>
    </div>
</template>
