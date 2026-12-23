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
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { id: number; name: string; quantity: string; credited: string; price: string; amount: string };
type Invoice = { id: number; number: string; customer: string | null; order: string | null; date: string; due: string; status: string; subtotal: string; tax: string; total: string; paid: string; credited: string; balance: string; overdue: boolean; lines: Line[] };
const props = defineProps<{ filters: { status: string }; statuses: string[]; invoices: Paginated<Invoice>; orders: { id: number; number: string }[]; today: string }>();
const { can } = usePermissions();
const status = ref(props.filters.status);
const run = () => router.get('/sales/invoices', status.value ? { status: status.value } : {}, { preserveState: true, replace: true });
const money = (v: string) => formatMoney(Number(v));

const open = ref(false);
const form = useForm({ sales_order_id: '', invoice_date: props.today });
const save = () => form.post('/sales/invoices', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset('sales_order_id'); } });

const act = (i: Invoice, a: 'post') => router.post(`/sales/invoices/${i.id}/${a}`, {}, { preserveScroll: true });
const discard = (i: Invoice) => router.delete(`/sales/invoices/${i.id}`, { preserveScroll: true });

const crediting = ref<Invoice | null>(null);
const credit = useForm({ note_date: props.today, reason: '', lines: [] as { invoice_line_id: number; quantity: string }[] });
const startCredit = (i: Invoice) => {
    crediting.value = i;
    credit.reset();
    credit.lines = i.lines.map((l) => ({ invoice_line_id: l.id, quantity: '' }));
};
const left = (l: Line) => Number(l.quantity) - Number(l.credited);
const saveCredit = () => {
    if (!crediting.value) return;
    credit.transform((d) => ({ ...d, lines: d.lines.filter((l) => l.quantity) }))
        .post(`/sales/invoices/${crediting.value.id}/credit`, { preserveScroll: true, onSuccess: () => { crediting.value = null; } });
};
</script>

<template>
    <Head title="Sales invoices" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Sales invoices" description="Invoice what has been delivered. A posted invoice goes on the customer's account; payments and credit notes reduce it.">
            <Button v-if="can('sales.invoices.create')" data-testid="new-invoice" @click="open = true"><Plus /> Invoice an order</Button>
        </PageHeader>
        <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All invoices' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" @update:model-value="run" />

        <div class="grid gap-3">
            <article v-for="i in invoices.data" :key="i.id" class="rounded-2xl border bg-card p-4" :data-testid="`invoice-${i.number}`">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h3 class="font-heading text-base font-semibold"><Link :href="`/sales/invoices/${i.id}`" class="hover:underline" data-testid="invoice-link">{{ i.number }}</Link> <span class="font-normal text-muted-foreground">· {{ i.customer }}</span></h3><p class="text-sm text-muted-foreground">{{ i.date }}, due {{ i.due }}{{ i.order ? ` · ${i.order}` : '' }}<span v-if="i.overdue" class="text-destructive"> · overdue</span></p></div>
                    <div class="flex items-center gap-3"><b class="tabular-nums">{{ money(i.total) }}</b><StatusPill :status="i.status === 'posted' && Number(i.balance) <= 0 ? 'paid' : i.status" /></div>
                </div>
                <ul class="mt-3 grid gap-1 text-sm">
                    <li v-for="l in i.lines" :key="l.id" class="flex justify-between gap-3"><span>{{ l.name }} × {{ Number(l.quantity) }}<span v-if="Number(l.credited) > 0" class="text-muted-foreground"> · {{ Number(l.credited) }} credited</span></span><span class="tabular-nums">{{ money(l.amount) }}</span></li>
                </ul>
                <p class="mt-2 text-right text-xs text-muted-foreground">Subtotal {{ money(i.subtotal) }} · VAT {{ money(i.tax) }}<template v-if="i.status === 'posted'"> · Paid {{ money(i.paid) }} · Credited {{ money(i.credited) }} · <b class="text-foreground">Owing {{ money(i.balance) }}</b></template></p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Button v-if="i.status === 'draft' && can('sales.invoices.post')" size="sm" :data-testid="`post-${i.number}`" @click="act(i, 'post')">Post</Button>
                    <Button v-if="i.status === 'draft' && can('sales.invoices.create')" size="sm" variant="ghost" :data-testid="`discard-${i.number}`" @click="discard(i)">Discard</Button>
                    <Button v-if="i.status === 'posted' && Number(i.balance) > 0 && can('sales.credit_notes.create')" size="sm" variant="outline" :data-testid="`credit-${i.number}`" @click="startCredit(i)">Issue credit note</Button>
                </div>
            </article>
            <p v-if="!invoices.data.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No invoices yet.</p>
        </div>
        <Pagination :page="invoices" />
        <p v-if="$page.props.errors?.document" class="text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Invoice an order</DialogTitle><DialogDescription>Only orders with delivered goods not yet invoiced are listed. The invoice covers exactly those goods.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Sales order" for="i-order" :error="form.errors.sales_order_id"><NativeSelect id="i-order" v-model="form.sales_order_id" :options="[{ value: '', label: 'Choose an order…' }, ...orders.map((o) => ({ value: String(o.id), label: o.number }))]" /></FormField>
                    <FormField label="Invoice date" for="i-date"><Input id="i-date" v-model="form.invoice_date" type="date" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-invoice">Create draft</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="crediting !== null" @update:open="(v) => { if (!v) crediting = null; }">
            <DialogContent v-if="crediting" class="sm:max-w-lg">
                <DialogHeader><DialogTitle>Credit note for {{ crediting.number }}</DialogTitle><DialogDescription>Enter the quantity being taken back or allowed on each line. The customer owes {{ money(crediting.balance) }}.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveCredit">
                    <div v-for="(l, idx) in crediting.lines" :key="l.id" class="grid grid-cols-[1fr_7rem] items-center gap-3 text-sm">
                        <label :for="`c-${l.id}`">{{ l.name }} <span class="text-muted-foreground">(up to {{ left(l) }})</span></label>
                        <Input :id="`c-${l.id}`" v-model="credit.lines[idx].quantity" type="number" step="any" min="0" :max="left(l)" />
                    </div>
                    <FormField label="Reason" for="c-reason" :error="credit.errors.reason"><Input id="c-reason" v-model="credit.reason" required /></FormField>
                    <FormField label="Date" for="c-date"><Input id="c-date" v-model="credit.note_date" type="date" required /></FormField>
                    <p v-if="credit.errors.lines" class="text-sm text-destructive" role="alert">{{ credit.errors.lines }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="crediting = null">Cancel</Button><Button type="submit" :disabled="credit.processing" data-testid="save-credit">Create credit note</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
