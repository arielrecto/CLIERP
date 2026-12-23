<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Invoice = { id: number; invoice_no: string; vendor: string; po: string; date: string; due: string | null; status: string; subtotal: string; vat: string; total: string; ewt_rate: string; ewt: string; net: string; issues: string[]; journal: string | null; lines: { sku: string; quantity: string; unit_price: string; amount: string }[] };
type BLine = { id: number; sku: string; name: string; unit_price: string; accepted: string; invoiced: string; billable: string };
type Billable = { id: number; number: string; vendor: string; ewt_rate: string | null; lines: BLine[] };
const props = defineProps<{ invoices: Paginated<Invoice>; invoiceable: Billable[]; today: string }>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));

const open = ref(false);
const form = useForm({ order_id: '', invoice_no: '', date: props.today, ewt_rate: '', lines: [] as { line_id: number; quantity: string; unit_price: string }[] });
const order = computed(() => props.invoiceable.find((o) => String(o.id) === form.order_id));
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m));
function openForm() { form.reset(); form.clearErrors(); form.date = props.today; open.value = true; }
function pick() {
    form.ewt_rate = order.value?.ewt_rate ? String(Number(order.value.ewt_rate)) : '';
    form.lines = (order.value?.lines ?? []).map((l) => ({ line_id: l.id, quantity: Number(l.billable) > 0 ? l.billable : '0', unit_price: l.unit_price }));
}
const sub = computed(() => form.lines.reduce((s, l) => s + Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100, 0));
const submit = () => form.transform((d) => ({ invoice_no: d.invoice_no, date: d.date, ewt_rate: d.ewt_rate === '' ? null : d.ewt_rate, lines: d.lines })).post(`/purchasing/orders/${form.order_id}/invoices`, { preserveScroll: true, onSuccess: () => (open.value = false) });
const release = (i: Invoice) => router.post(`/purchasing/invoices/${i.id}/release`, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Purchase invoices" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase invoices" description="A vendor's bill is matched three ways against the order, what was accepted, and the agreed price. A match posts at once; a mismatch is held until someone with override rights releases it.">
            <Button v-if="can('purchasing.invoices.create')" data-testid="new-invoice" @click="openForm"><Plus /> Record invoice</Button>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[860px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Invoice</th><th class="p-3 font-medium">Vendor</th><th class="p-3 font-medium">Order</th><th class="p-3 font-medium">Due</th><th class="p-3 text-right font-medium">Total</th><th class="p-3 text-right font-medium">Withholding</th><th class="p-3 text-right font-medium">Net payable</th><th class="p-3 font-medium">Match</th><th class="p-3" /></tr></thead>
                <tbody>
                    <template v-for="i in invoices.data" :key="i.id">
                        <tr class="border-b" :data-testid="`inv-${i.invoice_no}`">
                            <td class="p-3 font-mono"><Link :href="`/purchasing/invoices/${i.id}`" class="hover:underline" data-testid="bill-link">{{ i.invoice_no }}</Link> <button type="button" class="text-xs text-muted-foreground hover:underline" :aria-expanded="expanded.has(i.id)" @click="toggle(i.id)">items</button></td>
                            <td class="p-3">{{ i.vendor }}</td><td class="p-3 font-mono">{{ i.po }}</td><td class="p-3">{{ i.due ?? '—' }}</td>
                            <td class="p-3 text-right tabular-nums">{{ money(i.total) }}</td><td class="p-3 text-right tabular-nums">{{ money(i.ewt) }}</td><td class="p-3 text-right tabular-nums">{{ money(i.net) }}</td>
                            <td class="p-3"><StatusPill :status="i.status === 'posted' ? 'active' : 'closed'" /><span class="ml-1 text-xs text-muted-foreground" :data-testid="`inv-status-${i.invoice_no}`">{{ i.status === 'posted' ? 'Matched' : 'On hold' }}</span></td>
                            <td class="p-3 text-right"><Button v-if="i.status === 'on_hold' && can('purchasing.invoices.override')" size="sm" variant="outline" :data-testid="`release-${i.invoice_no}`" @click="release(i)">Release</Button></td>
                        </tr>
                        <tr v-if="expanded.has(i.id)" class="border-b bg-muted/30"><td colspan="9" class="p-3 text-sm">
                            <ul v-if="i.issues.length" class="mb-2 list-disc pl-5 text-amber-700 dark:text-amber-300"><li v-for="(m, k) in i.issues" :key="k">{{ m }}</li></ul>
                            <p v-if="i.journal" class="mb-2 text-muted-foreground">Posted as journal <span class="font-mono">{{ i.journal }}</span></p>
                            <table class="w-full"><tbody><tr v-for="(l, k) in i.lines" :key="k"><td class="py-1 font-mono">{{ l.sku }}</td><td class="py-1 text-right tabular-nums">{{ num(l.quantity) }} × {{ money(l.unit_price) }}</td><td class="py-1 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody></table>
                            <p class="mt-2 text-right text-muted-foreground">Subtotal {{ money(i.subtotal) }} · VAT {{ money(i.vat) }} · Withholding {{ num(i.ewt_rate) }}% {{ money(i.ewt) }}</p>
                        </td></tr>
                    </template>
                    <tr v-if="!invoices.data.length"><td colspan="9" class="p-6 text-center text-muted-foreground">No vendor invoices yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="invoices" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader><DialogTitle>Record vendor invoice</DialogTitle><DialogDescription>Pick the order, then enter what the invoice bills. Withholding is taken on the VAT-exclusive amount.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Purchase order" for="inv-po" :error="form.errors.order_id"><NativeSelect id="inv-po" v-model="form.order_id" :options="[{ value: '', label: 'Choose an order…' }, ...invoiceable.map((o) => ({ value: String(o.id), label: `${o.number} · ${o.vendor}` }))]" @update:model-value="pick" /></FormField>
                        <FormField label="Vendor's invoice number" for="inv-no" :error="form.errors.invoice_no"><Input id="inv-no" v-model="form.invoice_no" required /></FormField>
                        <FormField label="Invoice date" for="inv-date" :error="form.errors.date"><Input id="inv-date" v-model="form.date" type="date" required /></FormField>
                        <FormField label="Withholding % (EWT)" for="inv-ewt" :error="form.errors.ewt_rate"><Input id="inv-ewt" v-model="form.ewt_rate" type="number" min="0" max="100" step="0.01" placeholder="0" /></FormField>
                    </div>
                    <div v-for="(l, i) in form.lines" :key="l.line_id" class="grid items-end gap-2 rounded-xl border p-3 sm:grid-cols-[1fr_6.5rem_7rem]">
                        <div class="text-sm"><span class="font-mono">{{ order?.lines[i].sku }}</span> {{ order?.lines[i].name }}<span class="block text-muted-foreground">Accepted {{ num(order?.lines[i].accepted ?? '0') }} · already billed {{ num(order?.lines[i].invoiced ?? '0') }}</span></div>
                        <FormField label="Billed qty" :for="`inv-q-${i}`"><Input :id="`inv-q-${i}`" v-model="l.quantity" type="number" min="0" step="0.0001" /></FormField>
                        <FormField label="Unit price" :for="`inv-p-${i}`"><Input :id="`inv-p-${i}`" v-model="l.unit_price" type="number" min="0" step="0.0001" /></FormField>
                    </div>
                    <p v-if="order" class="text-sm text-muted-foreground">Subtotal {{ money(sub) }} (VAT is added from the order's line rates)</p>
                    <p v-if="form.errors.invoice_no" class="text-sm text-red-600" role="alert" data-testid="inv-error">{{ form.errors.invoice_no }}</p>
                    <p v-for="(m, k) in lineErrors" :key="k" class="text-sm text-red-600" role="alert">{{ m }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing || !order" data-testid="save-invoice">Record invoice</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
