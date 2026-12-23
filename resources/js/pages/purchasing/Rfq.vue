<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, ClipboardList, FileText } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import RecordLines, { type DocLine } from '@/components/foundation/record/RecordLines.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Quote = { id: number; vendor: string | null; vendor_id: number; status: string; lead_time_days: number | null; tax_rate: string; payment_term_id: number | null; notes: string | null; total: string | null; lowest: boolean; prices: Record<string, string> };
type Rfq = {
    id: number; number: string; status: string; reply_by: string; notes: string | null; requisition: { id: number; number: string } | null; order: { id: number; number: string } | null;
    lines: { id: number; sku: string | null; name: string | null; quantity: string }[]; quotations: Quote[];
};
const props = defineProps<{
    rfq: Rfq | null; terms: { id: number; name: string }[];
    vendors?: { id: number; name: string }[]; products?: { id: number; sku: string; name: string }[];
    requisitions?: { id: number; number: string; department: string }[]; today?: string; prefill?: { product_id: number; quantity: string }[];
}>();
const isNew = computed(() => props.rfq === null);
const BLANK: Rfq = { id: 0, number: '', status: 'open', reply_by: '', notes: null, requisition: null, order: null, lines: [], quotations: [] };
const { can } = usePermissions();
const r = computed(() => props.rfq ?? BLANK);
const manage = computed(() => can('purchasing.rfqs.manage'));
const canEdit = computed(() => (isNew.value || r.value.status === 'open') && manage.value);
const tabs = computed(() => isNew.value ? [] : [{ key: 'quotes', label: 'Compare quotations' }, { key: 'details', label: 'Details' }]);
const tab = ref('quotes');

const fields = () => ({ requisition_id: '', reply_by: r.value.reply_by, notes: r.value.notes ?? '', vendor_ids: [] as number[] });
const form = useForm(fields());
const newLines = ref<DocLine[]>(props.prefill?.length
    ? props.prefill.map((l) => ({ product_id: String(l.product_id), quantity: l.quantity, unit_price: '', tax_rate: '12' }))
    : [{ product_id: '', quantity: '', unit_price: '', tax_rate: '12' }]);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines') || k === 'vendor_ids').map(([, m]) => m).join(' '));
const invite = (id: number, on: boolean) => (form.vendor_ids = on ? [...form.vendor_ids, id] : form.vendor_ids.filter((v) => v !== id));
form.transform((d) => isNew.value
    ? { ...d, requisition_id: d.requisition_id || null, notes: d.notes || null, lines: d.requisition_id ? [] : newLines.value.filter((l) => l.product_id).map((l) => ({ product_id: Number(l.product_id), quantity: l.quantity })) }
    : { reply_by: d.reply_by, notes: d.notes || null });
const save = () => isNew.value
    ? form.post('/purchasing/rfqs')
    : form.put(`/purchasing/rfqs/${r.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/purchasing/rfqs'); return; } form.reset(); form.clearErrors(); };
const closeRfq = () => router.post(`/purchasing/rfqs/${r.value.id}/close`, {}, { preserveScroll: true });
const award = (q: Quote) => router.post(`/purchasing/rfqs/${r.value.id}/quotations/${q.id}/award`, {}, { preserveScroll: true });

const quoting = ref<Quote | null>(null);
const qForm = useForm({ lead_time_days: '', payment_term_id: '', tax_rate: '12', notes: '', prices: {} as Record<string, string> });
function openQuote(q: Quote) {
    qForm.clearErrors();
    qForm.defaults({ lead_time_days: q.lead_time_days?.toString() ?? '', payment_term_id: q.payment_term_id?.toString() ?? '', tax_rate: q.status === 'invited' ? '12' : q.tax_rate, notes: q.notes ?? '', prices: { ...q.prices } }).reset();
    quoting.value = q;
}
const saveQuote = () => quoting.value && qForm.transform((d) => ({ ...d, lead_time_days: d.lead_time_days || null, payment_term_id: d.payment_term_id || null, notes: d.notes || null }))
    .post(`/purchasing/rfqs/${r.value.id}/quotations/${quoting.value.id}`, { preserveScroll: true, onSuccess: () => (quoting.value = null) });
</script>

<template>
    <Head :title="isNew ? 'New request for quotation' : r.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="isNew ? 'New request for quotation' : r.number" :initials="isNew ? '+' : 'RF'" tone="sage" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/rfqs" class="underline">RFQs</Link> / {{ isNew ? 'New' : r.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="CalendarDays">Reply by {{ r.reply_by }}</RecordLine>
                <RecordLine :icon="ClipboardList">{{ r.lines.map((l) => `${l.name} × ${Number(l.quantity)}`).join(', ') }}</RecordLine>
                <RecordLine v-if="r.order" :icon="FileText">Awarded to <Link :href="`/purchasing/orders/${r.order.id}`" class="underline" data-testid="order-link">{{ r.order.number }}</Link></RecordLine>
            </template>
            <template v-if="!isNew" #status>
                <StatusPill :status="r.status" />
                <Button v-if="canEdit" size="sm" variant="ghost" data-testid="close-rfq" @click="closeRfq">Close without award</Button>
            </template>

            <template v-if="isNew">
                <RecordSection title="Request">
                    <RecordField v-model="form.requisition_id" label="From requisition" type="select" :options="[{ value: '', label: 'None, list items below' }, ...(requisitions ?? []).map((p) => ({ value: String(p.id), label: `${p.number} · ${p.department}` }))]" :error="form.errors.requisition_id" />
                    <RecordField v-model="form.reply_by" label="Reply by" type="date" :error="form.errors.reply_by" />
                    <RecordField v-model="form.notes" label="Notes" :error="form.errors.notes" />
                </RecordSection>
                <RecordSection v-if="!form.requisition_id" title="Items">
                    <RecordLines v-model="newLines" :products="products ?? []" />
                </RecordSection>
                <RecordSection title="Invite vendors">
                    <label v-for="v in vendors ?? []" :key="v.id" class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="form.vendor_ids.includes(v.id)" :data-testid="`invite-${v.name}`" @change="invite(v.id, ($event.target as HTMLInputElement).checked)"> {{ v.name }}</label>
                    <p v-if="lineErrors" class="text-sm text-destructive" role="alert">{{ lineErrors }}</p>
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'quotes'" title="Vendor quotations">
                <p class="text-sm text-muted-foreground">Lowest price is not always the pick: lead time and VAT count too.</p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Vendor</th><th class="p-2 text-right font-medium">Total (before VAT)</th><th class="p-2 font-medium">Lead time</th><th class="p-2 font-medium">VAT</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                        <tbody>
                            <tr v-for="q in r.quotations" :key="q.id" class="border-b last:border-0" :class="q.lowest ? 'bg-primary/5' : ''" :data-testid="`quote-${q.vendor}`">
                                <td class="p-2 font-medium"><Link :href="`/contacts/${q.vendor_id}`" class="hover:underline">{{ q.vendor }}</Link><span v-if="q.lowest" class="ml-2 rounded-full bg-primary/15 px-2 py-0.5 text-xs text-primary">Lowest</span></td>
                                <td class="p-2 text-right tabular-nums">{{ q.total ? formatMoney(Number(q.total)) : '—' }}</td>
                                <td class="p-2">{{ q.lead_time_days != null ? `${q.lead_time_days} days` : '—' }}</td>
                                <td class="p-2">{{ q.status === 'invited' ? '—' : `${Number(q.tax_rate)}%` }}</td>
                                <td class="p-2"><StatusPill :status="q.status" /></td>
                                <td class="p-2"><div class="flex justify-end gap-2">
                                    <Button v-if="canEdit" size="sm" variant="outline" :data-testid="`record-${q.vendor}`" @click="openQuote(q)">{{ q.status === 'invited' ? 'Record quotation' : 'Edit' }}</Button>
                                    <Button v-if="canEdit && q.status === 'received' && can('purchasing.orders.create')" size="sm" :data-testid="`award-${q.vendor}`" @click="award(q)">Award</Button>
                                </div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </RecordSection>

            <template v-else>
                <RecordSection title="Request">
                    <RecordField v-model="form.reply_by" label="Reply by" type="date" :readonly="!canEdit" :error="form.errors.reply_by" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only an open RFQ can be changed.</p>
                    <p v-if="r.requisition" class="text-sm">From <Link :href="`/purchasing/requisitions/${r.requisition.id}`" class="underline" data-testid="requisition-link">{{ r.requisition.number }}</Link>.</p>
                </RecordSection>
                <RecordSection title="Items">
                    <ul class="grid gap-1 text-sm"><li v-for="l in r.lines" :key="l.id" class="flex justify-between gap-3 border-t py-2"><span><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</span><span class="tabular-nums">{{ Number(l.quantity) }}</span></li></ul>
                </RecordSection>
            </template>
        </RecordSheet>
        <p v-if="$page.props.errors?.award || $page.props.errors?.close || $page.props.errors?.status" class="mt-3 text-sm text-destructive" role="alert">{{ $page.props.errors.award ?? $page.props.errors.close ?? $page.props.errors.status }}</p>

        <Dialog :open="!!quoting" @update:open="(v) => !v && (quoting = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Quotation from {{ quoting?.vendor }}</DialogTitle><DialogDescription>{{ r.number }}. A price per unit for every item, before VAT.</DialogDescription></DialogHeader>
                <form v-if="quoting" class="grid gap-4" @submit.prevent="saveQuote">
                    <FormField v-for="l in r.lines" :key="l.id" :label="`${l.name} × ${Number(l.quantity)}`" :for="`qp-${l.id}`"><Input :id="`qp-${l.id}`" v-model="qForm.prices[l.id]" type="number" min="0" step="0.0001" required /></FormField>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField label="Lead time (days)" for="q-lead"><Input id="q-lead" v-model="qForm.lead_time_days" type="number" min="0" step="1" /></FormField>
                        <FormField label="VAT %" for="q-vat"><Input id="q-vat" v-model="qForm.tax_rate" type="number" min="0" max="100" step="0.01" /></FormField>
                        <FormField label="Terms" for="q-terms"><NativeSelect id="q-terms" v-model="qForm.payment_term_id" :options="[{ value: '', label: '—' }, ...terms.map((t) => ({ value: String(t.id), label: t.name }))]" /></FormField>
                    </div>
                    <p v-if="qForm.errors.prices" class="text-sm text-red-600" role="alert">{{ qForm.errors.prices }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="quoting = null">Cancel</Button><Button type="submit" :disabled="qForm.processing" data-testid="save-quotation">Save quotation</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
