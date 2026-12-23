<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import LineEditor from '@/components/sales/LineEditor.vue';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { sku: string | null; name: string | null; unit: string | null; quantity: string; free: string; price: string; amount: string; rule: string | null };
type Quote = { id: number; number: string; customer: string | null; date: string; valid_until: string; status: string; subtotal: string; tax: string; total: string; notes: string | null; lines: Line[] };
const props = defineProps<{
    filters: { status: string }; quotations: Paginated<Quote>;
    customers: { id: number; name: string; type: string }[]; products: { id: number; sku: string; name: string; list_price: string; unit: string | null }[];
    warehouses: { id: number; code: string; name: string; is_default: boolean }[]; today: string; validUntil: string;
}>();
const { can } = usePermissions();
const statuses = ['draft', 'sent', 'accepted', 'declined', 'converted'];
const status = ref(props.filters.status);
const run = () => router.get('/sales/quotations', status.value ? { status: status.value } : {}, { preserveState: true, replace: true });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });

const open = ref(false);
const form = useForm({ contact_id: '', quote_date: props.today, valid_until: props.validUntil, notes: '', lines: [{ product_id: '', quantity: '', unit_price: '' }] });
const save = () => form.transform((d) => ({ ...d, notes: d.notes || null, lines: d.lines.filter((l) => l.product_id && l.quantity).map((l) => ({ ...l, unit_price: l.unit_price || null })) }))
    .post('/sales/quotations', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const act = (q: Quote, a: string) => router.post(`/sales/quotations/${q.id}/${a}`, {}, { preserveScroll: true });

const converting = ref<Quote | null>(null);
const warehouse = ref(String(props.warehouses.find((w) => w.is_default)?.id ?? ''));
const convert = () => converting.value && router.post(`/sales/quotations/${converting.value.id}/convert`, { warehouse_id: warehouse.value || null }, { onSuccess: () => (converting.value = null) });
</script>

<template>
    <Head title="Quotations" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Quotations" description="Prices come from the price rules for that customer. An accepted quotation becomes a sales order with the same lines and prices.">
            <Button v-if="can('sales.quotations.manage')" data-testid="new-quotation" @click="open = true"><Plus /> New quotation</Button>
        </PageHeader>
        <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" @update:model-value="run" />

        <div class="grid gap-3">
            <article v-for="q in quotations.data" :key="q.id" class="rounded-2xl border bg-card p-4" :data-testid="`quotation-${q.number}`">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h3 class="font-heading text-base font-semibold"><Link :href="`/sales/quotations/${q.id}`" class="hover:underline" data-testid="quotation-link">{{ q.number }}</Link> <span class="font-normal text-muted-foreground">· {{ q.customer }}</span></h3><p class="text-sm text-muted-foreground">{{ q.date }}, valid until {{ q.valid_until }}</p></div>
                    <div class="flex items-center gap-3"><b class="tabular-nums">{{ formatMoney(Number(q.total)) }}</b><StatusPill :status="q.status" /></div>
                </div>
                <ul class="mt-3 grid gap-1 text-sm">
                    <li v-for="(l, i) in q.lines" :key="i" class="flex justify-between gap-3"><span>{{ l.name }} × {{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span><span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></span><span class="tabular-nums">{{ formatMoney(Number(l.price)) }} → {{ formatMoney(Number(l.amount)) }}</span></li>
                </ul>
                <p class="mt-2 text-right text-xs text-muted-foreground">Subtotal {{ formatMoney(Number(q.subtotal)) }} · VAT {{ formatMoney(Number(q.tax)) }}</p>
                <div v-if="can('sales.quotations.manage')" class="mt-3 flex flex-wrap gap-2">
                    <Button v-if="q.status === 'draft'" size="sm" :data-testid="`send-${q.number}`" @click="act(q, 'send')">Mark as sent</Button>
                    <Button v-if="q.status === 'sent'" size="sm" :data-testid="`accept-${q.number}`" @click="act(q, 'accept')">Customer accepted</Button>
                    <Button v-if="q.status === 'accepted' && can('sales.orders.create')" size="sm" :data-testid="`convert-${q.number}`" @click="converting = q">Convert to order</Button>
                    <Button v-if="['draft', 'sent'].includes(q.status)" size="sm" variant="ghost" @click="act(q, 'decline')">Declined</Button>
                </div>
            </article>
            <p v-if="!quotations.data.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No quotations yet.</p>
        </div>
        <Pagination :page="quotations" />
        <p v-if="$page.props.errors?.document" class="text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>New quotation</DialogTitle><DialogDescription>Leave a price blank to use the price rules. Type one to override them.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Customer" for="q-cust" :error="form.errors.contact_id"><NativeSelect id="q-cust" v-model="form.contact_id" :options="[{ value: '', label: 'Choose a customer…' }, ...customers.map((c) => ({ value: String(c.id), label: c.name }))]" /></FormField>
                    <div class="grid grid-cols-2 gap-4"><FormField label="Date" for="q-date"><Input id="q-date" v-model="form.quote_date" type="date" required /></FormField><FormField label="Valid until" for="q-until" :error="form.errors.valid_until"><Input id="q-until" v-model="form.valid_until" type="date" required /></FormField></div>
                    <LineEditor v-model="form.lines" :products="products" :customer-id="form.contact_id" :error="form.errors.lines" />
                    <FormField label="Notes" for="q-notes"><Input id="q-notes" v-model="form.notes" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-quotation">Create quotation</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="converting !== null" @update:open="(v) => !v && (converting = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Convert {{ converting?.number }}</DialogTitle><DialogDescription>Choose where the goods will leave from. The order starts as a draft; approving it sets the stock aside.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="convert">
                    <FormField v-if="warehouses.length" label="From warehouse" for="q-wh"><NativeSelect id="q-wh" v-model="warehouse" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="converting = null">Cancel</Button><Button type="submit" data-testid="confirm-convert">Create order</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
