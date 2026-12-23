<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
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
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { sku: string; name: string; unit: string | null; quantity: string; unit_price: string; tax_rate: string; amount: string; accepted: string; invoiced: string };
type Order = { id: number; number: string; vendor: string; date: string; expected: string | null; status: string; subtotal: string; tax_total: string; total: string; notes: string | null; decision_note: string | null; approver: string | null; can_decide: boolean; lines: Line[] };
const props = defineProps<{
    filters: { q: string; status: string | null }; statuses: string[]; orders: Paginated<Order>;
    vendors: { id: number; name: string; payment_term_id: number | null }[]; terms: { id: number; name: string }[]; products: { id: number; sku: string; name: string }[]; today: string;
}>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));
const q = ref(props.filters.q);
const status = ref(props.filters.status ?? '');
const run = () => router.get('/purchasing/orders', { q: q.value || undefined, status: status.value || undefined }, { preserveState: true, replace: true });
const act = (o: Order, action: string, data: Record<string, string> = {}) => router.post(`/purchasing/orders/${o.id}/${action}`, data, { preserveScroll: true });
const tone = (s: string) => ({ for_approval: 'closed', draft: 'inactive', approved: 'active', partially_received: 'closed', received: 'active', rejected: 'locked', cancelled: 'locked' })[s] ?? 'inactive';

const open = ref(false);
const blank = () => ({ product_id: '', quantity: '', unit_price: '', tax_rate: '12' });
const form = useForm({ vendor_id: '', order_date: props.today, expected_date: '', payment_term_id: '', notes: '', lines: [blank()] });
const totals = computed(() => {
    let sub = 0, tax = 0;
    for (const l of form.lines) { const a = Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100; sub += a; tax += Math.round(a * Number(l.tax_rate || 0)) / 100; }
    return { sub, tax, total: sub + tax };
});
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m));
function openForm() { form.reset(); form.clearErrors(); form.lines = [blank()]; open.value = true; }
const create = () => form.transform((d) => ({ ...d, expected_date: d.expected_date || null, payment_term_id: d.payment_term_id || null })).post('/purchasing/orders', { preserveScroll: true, onSuccess: () => (open.value = false) });

const rejecting = ref<Order | null>(null);
const note = ref('');
function reject() { if (rejecting.value && note.value) { act(rejecting.value, 'reject', { note: note.value }); rejecting.value = null; note.value = ''; } }
</script>

<template>
    <Head title="Purchase orders" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase orders" description="Ordered, received and invoiced quantities are kept separate. An order needs the approver for its amount before goods can be received.">
            <Button v-if="can('purchasing.orders.create')" data-testid="new-order" @click="openForm"><Plus /> New purchase order</Button>
        </PageHeader>
        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <Input v-model="q" class="max-w-xs" placeholder="Search number or vendor" aria-label="Search orders" />
            <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" />
            <Button type="submit" variant="outline">Filter</Button>
        </form>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">PO</th><th class="p-3 font-medium">Vendor</th><th class="p-3 font-medium">Date</th><th class="p-3 text-right font-medium">Total</th><th class="p-3 font-medium">Approver</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <template v-for="o in orders.data" :key="o.id">
                        <tr class="border-b" :data-testid="`po-${o.number}`">
                            <td class="p-3 font-mono"><Link :href="`/purchasing/orders/${o.id}`" class="hover:underline" data-testid="po-link">{{ o.number }}</Link> <button type="button" class="text-xs text-muted-foreground hover:underline" :aria-expanded="expanded.has(o.id)" @click="toggle(o.id)">items</button></td>
                            <td class="p-3">{{ o.vendor }}</td><td class="p-3">{{ o.date }}</td><td class="p-3 text-right tabular-nums">{{ money(o.total) }}</td><td class="p-3">{{ o.approver }}</td>
                            <td class="p-3"><StatusPill :status="tone(o.status)" /><span class="ml-1 text-xs text-muted-foreground" :data-testid="`po-status-${o.number}`">{{ label(o.status) }}</span></td>
                            <td class="p-3"><div class="flex flex-wrap justify-end gap-2">
                                <Button v-if="o.status === 'draft' && can('purchasing.orders.create')" size="sm" variant="outline" :data-testid="`submit-${o.number}`" @click="act(o, 'submit')">Submit</Button>
                                <Button v-if="o.can_decide" size="sm" :data-testid="`approve-${o.number}`" @click="act(o, 'approve')">Approve</Button>
                                <Button v-if="o.can_decide" size="sm" variant="outline" @click="rejecting = o">Reject</Button>
                                <Button v-if="['draft', 'for_approval', 'approved'].includes(o.status) && can('purchasing.orders.cancel')" size="sm" variant="ghost" :data-testid="`cancel-${o.number}`" @click="act(o, 'cancel')">Cancel</Button>
                            </div></td>
                        </tr>
                        <tr v-if="expanded.has(o.id)" class="border-b bg-muted/30"><td colspan="7" class="p-3">
                            <p v-if="o.decision_note" class="mb-2 text-sm text-muted-foreground">Decision note: {{ o.decision_note }}</p>
                            <table class="w-full text-sm"><thead class="text-left text-muted-foreground"><tr><th class="py-1 font-medium">Item</th><th class="py-1 text-right font-medium">Ordered</th><th class="py-1 text-right font-medium">Received</th><th class="py-1 text-right font-medium">Invoiced</th><th class="py-1 text-right font-medium">Price</th><th class="py-1 text-right font-medium">VAT</th><th class="py-1 text-right font-medium">Amount</th></tr></thead>
                                <tbody><tr v-for="(l, i) in o.lines" :key="i"><td class="py-1"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-1 text-right tabular-nums">{{ num(l.quantity) }} {{ l.unit }}</td><td class="py-1 text-right tabular-nums">{{ num(l.accepted) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.invoiced) }}</td><td class="py-1 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.tax_rate) }}%</td><td class="py-1 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                                <tfoot><tr><td colspan="6" class="py-1 text-right text-muted-foreground">Subtotal · VAT · Total</td><td class="py-1 text-right tabular-nums">{{ money(o.subtotal) }} · {{ money(o.tax_total) }} · <strong>{{ money(o.total) }}</strong></td></tr></tfoot></table>
                        </td></tr>
                    </template>
                    <tr v-if="!orders.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No purchase orders yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="orders" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader><DialogTitle>New purchase order</DialogTitle><DialogDescription>Prices are VAT-exclusive. The VAT rate you pick is copied onto the line, so later rate changes never alter this order.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="create">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Vendor" for="po-vendor" :error="form.errors.vendor_id"><NativeSelect id="po-vendor" v-model="form.vendor_id" :options="[{ value: '', label: 'Choose a vendor…' }, ...vendors.map((v) => ({ value: String(v.id), label: v.name }))]" /></FormField>
                        <FormField label="Payment terms (blank = vendor default)" for="po-terms"><NativeSelect id="po-terms" v-model="form.payment_term_id" :options="[{ value: '', label: 'Vendor default' }, ...terms.map((t) => ({ value: String(t.id), label: t.name }))]" /></FormField>
                        <FormField label="Order date" for="po-date" :error="form.errors.order_date"><Input id="po-date" v-model="form.order_date" type="date" required /></FormField>
                        <FormField label="Expected delivery" for="po-exp" :error="form.errors.expected_date"><Input id="po-exp" v-model="form.expected_date" type="date" /></FormField>
                    </div>
                    <div class="grid gap-2">
                        <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-[1fr_5.5rem_6.5rem_5.5rem_auto] items-center gap-2">
                            <NativeSelect v-model="l.product_id" :aria-label="`Item ${i + 1}`" :options="[{ value: '', label: 'Item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" />
                            <Input v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="Qty" :aria-label="`Quantity ${i + 1}`" />
                            <Input v-model="l.unit_price" type="number" min="0" step="0.0001" placeholder="Price" :aria-label="`Price ${i + 1}`" />
                            <NativeSelect v-model="l.tax_rate" :aria-label="`VAT ${i + 1}`" :options="[{ value: '12', label: 'VAT 12%' }, { value: '0', label: 'No VAT' }]" />
                            <Button type="button" variant="ghost" size="icon" :disabled="form.lines.length <= 1" :aria-label="`Remove line ${i + 1}`" @click="form.lines.splice(i, 1)"><Trash2 /></Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.lines.push(blank())"><Plus /> Add line</Button>
                    </div>
                    <p class="text-sm text-muted-foreground" data-testid="po-totals">Subtotal {{ money(totals.sub) }} · VAT {{ money(totals.tax) }} · Total <strong>{{ money(totals.total) }}</strong></p>
                    <p v-for="(m, k) in lineErrors" :key="k" class="text-sm text-red-600" role="alert" data-testid="po-error">{{ m }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-order">Save as draft</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!rejecting" @update:open="(v) => !v && (rejecting = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ rejecting?.number }}</DialogTitle><DialogDescription>Say why, so the buyer can correct it.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="po-reason"><Input id="po-reason" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = null">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
