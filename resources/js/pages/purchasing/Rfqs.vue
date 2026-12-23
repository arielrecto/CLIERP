<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Quote = { id: number; vendor: string | null; status: string; lead_time_days: number | null; tax_rate: string; payment_term_id: number | null; notes: string | null; total: string | null; lowest: boolean; prices: Record<string, string> };
type Rfq = { id: number; number: string; status: string; reply_by: string; notes: string | null; requisition_id: number | null; purchase_order_id: number | null; lines: { id: number; sku: string | null; name: string | null; quantity: string }[]; quotations: Quote[] };
const props = defineProps<{
    rfqs: Paginated<Rfq>; vendors: { id: number; name: string }[]; terms: { id: number; name: string }[]; products: { id: number; sku: string; name: string }[];
    requisitions: { id: number; number: string; department: string }[]; today: string; prefill: { product_id: number; quantity: string }[];
}>();
const { can } = usePermissions();
const manage = computed(() => can('purchasing.rfqs.manage'));

const open = ref(false);
const blank = () => ({ product_id: '', quantity: '' });
const form = useForm({ requisition_id: '', reply_by: '', notes: '', vendor_ids: [] as number[], lines: [blank()] });
const fromRequisition = computed(() => !!form.requisition_id);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines') || k === 'vendor_ids').map(([, m]) => m));
function openForm() { form.reset(); form.clearErrors(); form.lines = [blank()]; form.vendor_ids = []; open.value = true; }
function create() {
    form.transform((d) => ({ ...d, requisition_id: d.requisition_id || null, notes: d.notes || null, lines: d.requisition_id ? [] : d.lines })).post('/purchasing/rfqs', { preserveScroll: true, onSuccess: () => (open.value = false) });
}
if (props.prefill.length) {
    // Arrived from Inventory's replenishment list with items to quote.
    form.lines = props.prefill.map((l) => ({ product_id: String(l.product_id), quantity: l.quantity }));
    open.value = true;
}
const invite = (id: number, on: boolean) => (form.vendor_ids = on ? [...form.vendor_ids, id] : form.vendor_ids.filter((v) => v !== id));

const quoting = ref<{ rfq: Rfq; quote: Quote } | null>(null);
const qForm = useForm({ lead_time_days: '', payment_term_id: '', tax_rate: '12', notes: '', prices: {} as Record<string, string> });
function openQuote(rfq: Rfq, quote: Quote) {
    qForm.clearErrors();
    qForm.defaults({ lead_time_days: quote.lead_time_days?.toString() ?? '', payment_term_id: quote.payment_term_id?.toString() ?? '', tax_rate: quote.status === 'invited' ? '12' : quote.tax_rate, notes: quote.notes ?? '', prices: { ...quote.prices } }).reset();
    quoting.value = { rfq, quote };
}
function saveQuote() {
    if (!quoting.value) return;
    qForm.transform((d) => ({ ...d, lead_time_days: d.lead_time_days || null, payment_term_id: d.payment_term_id || null, notes: d.notes || null })).post(`/purchasing/rfqs/${quoting.value.rfq.id}/quotations/${quoting.value.quote.id}`, { preserveScroll: true, onSuccess: () => (quoting.value = null) });
}
const award = (r: Rfq, q: Quote) => router.post(`/purchasing/rfqs/${r.id}/quotations/${q.id}/award`, {}, { preserveScroll: true });
const closeRfq = (r: Rfq) => router.post(`/purchasing/rfqs/${r.id}/close`, {}, { preserveScroll: true });
</script>

<template>
    <Head title="RFQs and quotations" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="RFQs and vendor quotations" description="Ask several vendors for a price, record what each one offers, compare them side by side, and award the best to a draft purchase order. Lowest price is not always the pick: lead time and VAT count too.">
            <Button v-if="manage" data-testid="new-rfq" @click="openForm"><Plus /> New RFQ</Button>
        </PageHeader>

        <SectionCard v-for="r in rfqs.data" :key="r.id" :title="r.number" :subtitle="`Reply by ${r.reply_by}`">
            <div class="mb-3 flex flex-wrap items-center gap-2" :data-testid="`rfq-${r.number}`">
                <Link :href="`/purchasing/rfqs/${r.id}`" class="font-mono text-sm hover:underline" data-testid="rfq-link">{{ r.number }}</Link><StatusPill :status="r.status" />
                <span class="text-sm text-muted-foreground">{{ r.lines.map((l) => `${l.name} × ${Number(l.quantity)}`).join(', ') }}</span>
                <Button v-if="manage && r.status === 'open'" size="sm" variant="ghost" class="ml-auto" @click="closeRfq(r)">Close without award</Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Vendor</th><th class="p-2 text-right font-medium">Total (before VAT)</th><th class="p-2 font-medium">Lead time</th><th class="p-2 font-medium">VAT</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                    <tbody>
                        <tr v-for="q in r.quotations" :key="q.id" class="border-b last:border-0" :class="q.lowest ? 'bg-primary/5' : ''" :data-testid="`quote-${r.number}-${q.vendor}`">
                            <td class="p-2 font-medium">{{ q.vendor }}<span v-if="q.lowest" class="ml-2 rounded-full bg-primary/15 px-2 py-0.5 text-xs text-primary">Lowest</span></td>
                            <td class="p-2 text-right tabular-nums">{{ q.total ? formatMoney(Number(q.total)) : '—' }}</td>
                            <td class="p-2">{{ q.lead_time_days != null ? `${q.lead_time_days} days` : '—' }}</td>
                            <td class="p-2">{{ q.status === 'invited' ? '—' : `${Number(q.tax_rate)}%` }}</td>
                            <td class="p-2"><StatusPill :status="q.status" /></td>
                            <td class="p-2"><div class="flex justify-end gap-2">
                                <Button v-if="manage && r.status === 'open'" size="sm" variant="outline" :data-testid="`record-${q.vendor}`" @click="openQuote(r, q)">{{ q.status === 'invited' ? 'Record quotation' : 'Edit' }}</Button>
                                <Button v-if="manage && r.status === 'open' && q.status === 'received' && can('purchasing.orders.create')" size="sm" :data-testid="`award-${q.vendor}`" @click="award(r, q)">Award</Button>
                            </div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="r.purchase_order_id" class="mt-3 text-sm text-muted-foreground">Awarded: a draft purchase order was created. <a class="underline" href="/purchasing/orders">Open purchase orders</a></p>
        </SectionCard>
        <p v-if="!rfqs.data.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No requests for quotation yet.</p>
        <Pagination :page="rfqs" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>New request for quotation</DialogTitle><DialogDescription>Quote an approved requisition, or list the items yourself.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="create">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="From requisition" for="rfq-pr" :error="form.errors.requisition_id"><NativeSelect id="rfq-pr" v-model="form.requisition_id" :options="[{ value: '', label: 'None, list items below' }, ...requisitions.map((p) => ({ value: String(p.id), label: `${p.number} · ${p.department}` }))]" /></FormField>
                        <FormField label="Reply by" for="rfq-by" :error="form.errors.reply_by"><Input id="rfq-by" v-model="form.reply_by" type="date" :min="today" required /></FormField>
                    </div>
                    <div v-if="!fromRequisition" class="grid gap-2">
                        <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-[1fr_7rem_auto] items-center gap-2">
                            <NativeSelect v-model="l.product_id" :aria-label="`Item ${i + 1}`" :options="[{ value: '', label: 'Item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" />
                            <Input v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="Qty" :aria-label="`Quantity ${i + 1}`" />
                            <Button type="button" variant="ghost" size="icon" :disabled="form.lines.length <= 1" :aria-label="`Remove line ${i + 1}`" @click="form.lines.splice(i, 1)"><Trash2 /></Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.lines.push(blank())"><Plus /> Add item</Button>
                    </div>
                    <fieldset class="grid gap-1.5"><legend class="mb-1 text-sm font-medium">Invite vendors</legend>
                        <label v-for="v in vendors" :key="v.id" class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="form.vendor_ids.includes(v.id)" :data-testid="`invite-${v.name}`" @change="invite(v.id, ($event.target as HTMLInputElement).checked)"> {{ v.name }}</label>
                    </fieldset>
                    <p v-for="(m, k) in lineErrors" :key="k" class="text-sm text-red-600" role="alert">{{ m }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-rfq">Send RFQ</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!quoting" @update:open="(v) => !v && (quoting = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Quotation from {{ quoting?.quote.vendor }}</DialogTitle><DialogDescription>{{ quoting?.rfq.number }}. A price per unit for every item, before VAT.</DialogDescription></DialogHeader>
                <form v-if="quoting" class="grid gap-4" @submit.prevent="saveQuote">
                    <FormField v-for="l in quoting.rfq.lines" :key="l.id" :label="`${l.name} × ${Number(l.quantity)}`" :for="`qp-${l.id}`"><Input :id="`qp-${l.id}`" v-model="qForm.prices[l.id]" type="number" min="0" step="0.0001" required /></FormField>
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
