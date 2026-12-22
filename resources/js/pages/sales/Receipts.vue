<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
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

type Receipt = { id: number; number: string; customer: string | null; date: string; status: string; reference: string | null; amount: string; invoices: number };
type Owing = { id: number; contact_id: number; number: string; due: string; balance: string };
const props = defineProps<{ receipts: Paginated<Receipt>; customers: { id: number; name: string }[]; owing: Owing[]; methods: { id: number; name: string; account_code: string | null }[]; today: string }>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));

const open = ref(false);
const form = useForm({ contact_id: '', receipt_date: props.today, payment_method_id: '', reference: '', allocations: [] as { invoice_id: number; amount: string }[] });
const invoices = computed(() => props.owing.filter((o) => String(o.contact_id) === form.contact_id));
const pick = (id: string) => {
    form.contact_id = id;
    form.allocations = props.owing.filter((o) => String(o.contact_id) === id).map((o) => ({ invoice_id: o.id, amount: '' }));
};
const total = computed(() => form.allocations.reduce((a, l) => a + Number(l.amount || 0), 0));
const save = () => form.transform((d) => ({ ...d, payment_method_id: d.payment_method_id || null, reference: d.reference || null, allocations: d.allocations.filter((l) => l.amount) }))
    .post('/sales/receipts', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });

const depositing = ref<Receipt | null>(null);
const dep = useForm({ bank_account: '11130', deposit_date: props.today });
const saveDeposit = () => {
    if (!depositing.value) return;
    dep.post(`/sales/receipts/${depositing.value.id}/deposit`, { preserveScroll: true, onSuccess: () => { depositing.value = null; } });
};
</script>

<template>
    <Head title="Payments received" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Payments received" description="A payment clears its invoices at once. Cash and checks wait in Payments to deposit until you deposit them to the bank.">
            <Button v-if="can('sales.receipts.create')" data-testid="new-receipt" @click="open = true"><Plus /> Record a payment</Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Receipt</th><th class="p-3">Customer</th><th class="p-3">Date</th><th class="p-3">Reference</th><th class="p-3 text-right">Amount</th><th class="p-3">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="r in receipts.data" :key="r.id" class="border-t" :data-testid="`receipt-${r.number}`">
                        <td class="p-3 font-medium">{{ r.number }}</td><td class="p-3">{{ r.customer }}</td><td class="p-3">{{ r.date }}</td><td class="p-3">{{ r.reference }}</td>
                        <td class="p-3 text-right tabular-nums">{{ money(r.amount) }}</td><td class="p-3"><StatusPill :status="r.status" /></td>
                        <td class="p-3 text-right"><Button v-if="r.status === 'to_deposit' && can('sales.receipts.create')" size="sm" variant="outline" :data-testid="`deposit-${r.number}`" @click="depositing = r">Deposit</Button></td>
                    </tr>
                    <tr v-if="!receipts.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No payments recorded yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="receipts" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Record a payment</DialogTitle><DialogDescription>Type how much of each unpaid invoice this payment covers.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Customer" for="r-cust"><NativeSelect id="r-cust" :model-value="form.contact_id" :options="[{ value: '', label: 'Choose a customer…' }, ...customers.map((c) => ({ value: String(c.id), label: c.name }))]" @update:model-value="pick(String($event))" /></FormField>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Date" for="r-date"><Input id="r-date" v-model="form.receipt_date" type="date" required /></FormField>
                        <FormField label="Method" for="r-method" :error="form.errors.payment_method_id"><NativeSelect id="r-method" v-model="form.payment_method_id" :options="[{ value: '', label: 'Cash' }, ...methods.map((m) => ({ value: String(m.id), label: m.name }))]" /></FormField>
                    </div>
                    <FormField label="Reference (check or transfer number)" for="r-ref"><Input id="r-ref" v-model="form.reference" /></FormField>
                    <div v-for="(o, idx) in invoices" :key="o.id" class="grid grid-cols-[1fr_8rem] items-center gap-3 text-sm">
                        <label :for="`a-${o.id}`">{{ o.number }} <span class="text-muted-foreground">· owing {{ money(o.balance) }}, due {{ o.due }}</span></label>
                        <Input :id="`a-${o.id}`" v-model="form.allocations[idx].amount" type="number" step="0.01" min="0" :max="o.balance" />
                    </div>
                    <p v-if="form.errors.allocations" class="text-sm text-destructive" role="alert">{{ form.errors.allocations }}</p>
                    <p class="text-right text-sm">Payment total <b data-testid="receipt-total">{{ money(total) }}</b></p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-receipt">Record payment</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="depositing !== null" @update:open="(v) => { if (!v) depositing = null; }">
            <DialogContent v-if="depositing" class="sm:max-w-md">
                <DialogHeader><DialogTitle>Deposit {{ depositing.number }}</DialogTitle><DialogDescription>Moves {{ money(depositing.amount) }} from Payments to deposit into the bank account.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveDeposit">
                    <FormField label="Bank account code" for="d-acct" :error="dep.errors.bank_account"><Input id="d-acct" v-model="dep.bank_account" required pattern="\d{5}" /></FormField>
                    <FormField label="Deposit date" for="d-date"><Input id="d-date" v-model="dep.deposit_date" type="date" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="depositing = null">Cancel</Button><Button type="submit" :disabled="dep.processing" data-testid="save-deposit">Deposit</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
