<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, Store, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';

type Line = { sku: string; name: string; unit: string | null; quantity: string; unit_price: string; tax_rate: string; amount: string; accepted: string; invoiced: string };
type Order = {
    id: number; number: string; vendor: string; vendor_id: number; date: string; expected: string | null; status: string; subtotal: string; tax_total: string; total: string;
    notes: string | null; decision_note: string | null; payment_term_id: number | null; approver: string | null; can_decide: boolean; lines: Line[];
    receipts: { id: number; number: string; date: string; note: string | null }[];
    invoices: { id: number; number: string; date: string; due: string | null; status: string; total: string; balance: string }[];
};
const props = defineProps<{ order: Order; terms: { id: number; name: string }[] }>();
const { can } = usePermissions();
const o = computed(() => props.order);
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const tone = (s: string) => ({ for_approval: 'closed', draft: 'inactive', approved: 'active', partially_received: 'closed', received: 'active', rejected: 'locked', cancelled: 'locked' })[s] ?? 'inactive';
// Only a draft can still change; once submitted the order stands as approved.
const canEdit = computed(() => o.value.status === 'draft' && can('purchasing.orders.create'));
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }, { key: 'documents', label: 'Receipts & bills' }];
const tab = ref('details');

const fields = () => ({ expected_date: o.value.expected ?? '', payment_term_id: o.value.payment_term_id ? String(o.value.payment_term_id) : '', notes: o.value.notes ?? '' });
const form = useForm(fields());
const save = () => form.transform((d) => ({ ...d, expected_date: d.expected_date || null, payment_term_id: d.payment_term_id || null, notes: d.notes || null }))
    .put(`/purchasing/orders/${o.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const act = (action: string, data: Record<string, string> = {}) => router.post(`/purchasing/orders/${o.value.id}/${action}`, data, { preserveScroll: true });

const rejecting = ref(false);
const note = ref('');
function reject() { if (note.value) { act('reject', { note: note.value }); rejecting.value = false; note.value = ''; } }
</script>

<template>
    <Head :title="o.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="o.number" :initials="o.vendor.slice(0, 2)" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/orders" class="underline">Purchase orders</Link> / {{ o.number }}</p></template>
            <template #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${o.vendor_id}`" class="underline">{{ o.vendor }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">Ordered {{ o.date }}<template v-if="o.expected"> · due {{ o.expected }}</template></RecordLine>
                <RecordLine :icon="Wallet">{{ money(o.total) }} <span class="text-muted-foreground">incl. VAT</span></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="tone(o.status)" /><span class="text-sm text-muted-foreground" data-testid="po-status">{{ label(o.status) }}</span>
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="o.status === 'draft' && can('purchasing.orders.create')" size="sm" variant="outline" data-testid="submit-order" @click="act('submit')">Submit</Button>
                    <Button v-if="o.can_decide" size="sm" data-testid="approve-order" @click="act('approve')">Approve</Button>
                    <Button v-if="o.can_decide" size="sm" variant="outline" data-testid="reject-order" @click="rejecting = true">Reject</Button>
                    <Button v-if="['draft', 'for_approval', 'approved'].includes(o.status) && can('purchasing.orders.cancel')" size="sm" variant="ghost" data-testid="cancel-order" @click="act('cancel')">Cancel</Button>
                </div>
            </template>

            <template v-if="tab === 'details'">
                <RecordSection title="Order">
                    <RecordField :model-value="o.vendor" label="Vendor" readonly />
                    <RecordField :model-value="o.date" label="Order date" readonly />
                    <RecordField v-model="form.expected_date" label="Expected delivery" type="date" :readonly="!canEdit" :error="form.errors.expected_date" />
                    <RecordField v-model="form.payment_term_id" label="Payment terms" type="select" :options="[{ value: '', label: 'Vendor default' }, ...terms.map((t) => ({ value: String(t.id), label: t.name }))]" :readonly="!canEdit" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft order can be changed.</p>
                </RecordSection>
                <RecordSection title="Approval">
                    <RecordField :model-value="o.approver ?? 'No approval needed'" label="Approver for this amount" readonly />
                    <RecordField v-if="o.decision_note" :model-value="o.decision_note" label="Decision note" readonly />
                </RecordSection>
                <RecordSection title="Amounts">
                    <RecordField :model-value="money(o.subtotal)" label="Subtotal" readonly />
                    <RecordField :model-value="money(o.tax_total)" label="VAT" readonly />
                    <RecordField :model-value="money(o.total)" label="Total" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Ordered</th><th class="py-2 text-right font-medium">Received</th><th class="py-2 text-right font-medium">Invoiced</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">VAT</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, i) in o.lines" :key="i" class="border-t"><td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ num(l.quantity) }} {{ l.unit }}</td><td class="py-2 text-right tabular-nums">{{ num(l.accepted) }}</td><td class="py-2 text-right tabular-nums">{{ num(l.invoiced) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="py-2 text-right tabular-nums">{{ num(l.tax_rate) }}%</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
            </RecordSection>

            <template v-else>
                <RecordSection title="Goods receipts">
                    <p v-if="!o.receipts.length" class="text-sm text-muted-foreground">Nothing received yet.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="r in o.receipts" :key="r.id" class="flex gap-4"><span class="font-mono">{{ r.number }}</span><span>{{ r.date }}</span><span class="text-muted-foreground">{{ r.note }}</span></li></ul>
                </RecordSection>
                <RecordSection title="Vendor bills">
                    <p v-if="!o.invoices.length" class="text-sm text-muted-foreground">No bill recorded yet.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="i in o.invoices" :key="i.id" class="flex flex-wrap items-center gap-4"><span class="font-mono">{{ i.number }}</span><span>{{ i.date }}</span><span class="tabular-nums">{{ money(i.total) }}</span><span class="text-muted-foreground">balance {{ money(i.balance) }}</span><StatusPill :status="i.status" /></li></ul>
                </RecordSection>
            </template>
        </RecordSheet>

        <Dialog v-model:open="rejecting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ o.number }}</DialogTitle><DialogDescription>Say why, so the buyer can correct it.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="po-reason"><Input id="po-reason" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = false">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
