<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, UserRound, Wallet } from '@lucide/vue';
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
import { formatMoney } from '@/lib/format';

type Line = { id: number; name: string; quantity: string; credited: string; price: string; amount: string };
type Invoice = {
    id: number; number: string; customer: string | null; customer_id: number; order: { id: number; number: string } | null; date: string; due: string; status: string; subtotal: string; tax: string;
    total: string; paid: string; credited: string; balance: string; notes: string | null; journal: string | null; overdue: boolean; lines: Line[];
    credit_notes: { id: number; number: string; date: string; reason: string; total: string }[]; payments: { number: string; date: string | null; amount: string }[];
};
const props = defineProps<{ invoice: Invoice; today: string }>();
const { can } = usePermissions();
const i = computed(() => props.invoice);
const money = (v: string | number) => formatMoney(Number(v));
const canEdit = computed(() => i.value.status === 'draft' && can('sales.invoices.create'));
const shown = computed(() => (i.value.status === 'posted' && Number(i.value.balance) <= 0 ? 'paid' : i.value.status));
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }, { key: 'payments', label: 'Payments & credits' }];
const tab = ref('details');

const fields = () => ({ due_date: i.value.due, notes: i.value.notes ?? '' });
const form = useForm(fields());
const save = () => form.transform((d) => ({ ...d, notes: d.notes || null })).put(`/sales/invoices/${i.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const post = () => router.post(`/sales/invoices/${i.value.id}/post`, {}, { preserveScroll: true });
const drop = () => router.delete(`/sales/invoices/${i.value.id}`);

const crediting = ref(false);
const credit = useForm({ note_date: props.today, reason: '', lines: [] as { invoice_line_id: number; quantity: string }[] });
const startCredit = () => { credit.reset(); credit.lines = i.value.lines.map((l) => ({ invoice_line_id: l.id, quantity: '' })); crediting.value = true; };
const left = (l: Line) => Number(l.quantity) - Number(l.credited);
const saveCredit = () => credit.transform((d) => ({ ...d, lines: d.lines.filter((l) => l.quantity) })).post(`/sales/invoices/${i.value.id}/credit`, { preserveScroll: true, onSuccess: () => { crediting.value = false; } });
</script>

<template>
    <Head :title="i.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="i.number" :initials="(i.customer ?? 'IN').slice(0, 2)" tone="pink" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/invoices" class="underline">Sales invoices</Link> / {{ i.number }}</p></template>
            <template #lines>
                <RecordLine :icon="UserRound"><Link :href="`/contacts/${i.customer_id}`" class="underline">{{ i.customer }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ i.date }} · due {{ i.due }}<span v-if="i.overdue" class="text-destructive"> · overdue</span></RecordLine>
                <RecordLine :icon="Wallet">{{ money(i.total) }}<template v-if="i.status === 'posted'"> · <b>owing {{ money(i.balance) }}</b></template></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="shown" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="i.status === 'draft' && can('sales.invoices.post')" size="sm" data-testid="post-invoice" @click="post">Post</Button>
                    <Button v-if="i.status === 'draft' && can('sales.invoices.create')" size="sm" variant="ghost" data-testid="discard-invoice" @click="drop">Discard</Button>
                    <Button v-if="i.status === 'posted' && Number(i.balance) > 0 && can('sales.credit_notes.create')" size="sm" variant="outline" data-testid="credit-invoice" @click="startCredit">Issue credit note</Button>
                </div>
            </template>

            <template v-if="tab === 'details'">
                <RecordSection title="Invoice">
                    <RecordField :model-value="i.customer ?? ''" label="Customer" readonly />
                    <RecordField :model-value="i.date" label="Invoice date" readonly />
                    <RecordField v-model="form.due_date" label="Due date" type="date" :readonly="!canEdit" :error="form.errors.due_date" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft invoice can be changed.</p>
                </RecordSection>
                <RecordSection v-if="i.order" title="Sales order"><p class="text-sm">Made from <Link :href="`/sales/orders/${i.order.id}`" class="underline" data-testid="order-link">{{ i.order.number }}</Link>.</p></RecordSection>
                <RecordSection title="Amounts">
                    <RecordField :model-value="money(i.subtotal)" label="Subtotal" readonly />
                    <RecordField :model-value="money(i.tax)" label="VAT" readonly />
                    <RecordField :model-value="money(i.total)" label="Total" readonly />
                    <template v-if="i.status === 'posted'">
                        <RecordField :model-value="money(i.paid)" label="Paid" readonly />
                        <RecordField :model-value="money(i.credited)" label="Credited" readonly />
                        <RecordField :model-value="money(i.balance)" label="Owing" readonly />
                        <RecordField v-if="i.journal" :model-value="i.journal" label="Journal entry" readonly />
                    </template>
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[480px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Credited</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="l in i.lines" :key="l.id" class="border-t"><td class="py-2">{{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ Number(l.quantity) }}</td><td class="py-2 text-right tabular-nums">{{ Number(l.credited) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
            </RecordSection>

            <template v-else>
                <RecordSection title="Payments received">
                    <p v-if="!i.payments.length" class="text-sm text-muted-foreground">No payment yet.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="(p, k) in i.payments" :key="k" class="flex gap-4"><span class="font-mono">{{ p.number }}</span><span>{{ p.date }}</span><span class="tabular-nums">{{ money(p.amount) }}</span></li></ul>
                </RecordSection>
                <RecordSection title="Credit notes">
                    <p v-if="!i.credit_notes.length" class="text-sm text-muted-foreground">No credit note issued.</p>
                    <ul class="grid gap-1 text-sm"><li v-for="n in i.credit_notes" :key="n.id" class="flex gap-4"><span class="font-mono">{{ n.number }}</span><span>{{ n.date }}</span><span class="tabular-nums">{{ money(n.total) }}</span><span class="text-muted-foreground">{{ n.reason }}</span></li></ul>
                </RecordSection>
            </template>
        </RecordSheet>
        <p v-if="$page.props.errors?.document" class="mt-3 text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="crediting">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader><DialogTitle>Credit note for {{ i.number }}</DialogTitle><DialogDescription>Enter the quantity being taken back or allowed on each line. The customer owes {{ money(i.balance) }}.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveCredit">
                    <div v-for="(l, idx) in i.lines" :key="l.id" class="grid grid-cols-[1fr_7rem] items-center gap-3 text-sm">
                        <label :for="`c-${l.id}`">{{ l.name }} <span class="text-muted-foreground">(up to {{ left(l) }})</span></label>
                        <Input :id="`c-${l.id}`" v-model="credit.lines[idx].quantity" type="number" step="any" min="0" :max="left(l)" />
                    </div>
                    <FormField label="Reason" for="c-reason" :error="credit.errors.reason"><Input id="c-reason" v-model="credit.reason" required /></FormField>
                    <FormField label="Date" for="c-date"><Input id="c-date" v-model="credit.note_date" type="date" required /></FormField>
                    <p v-if="credit.errors.lines" class="text-sm text-destructive" role="alert">{{ credit.errors.lines }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="crediting = false">Cancel</Button><Button type="submit" :disabled="credit.processing" data-testid="save-credit">Create credit note</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
