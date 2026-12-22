<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Payment = { id: number; number: string; vendor: string | null; date: string; reference: string | null; amount: string; invoices: number };
type Owed = { id: number; vendor_id: number; number: string; due: string | null; balance: string };
const props = defineProps<{ payments: Paginated<Payment>; vendors: { id: number; name: string }[]; owed: Owed[]; methods: { id: number; name: string; account_code: string | null }[]; today: string }>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));

const open = ref(false);
const form = useForm({ vendor_id: '', payment_date: props.today, payment_method_id: '', reference: '', allocations: [] as { invoice_id: number; amount: string }[] });
const invoices = computed(() => props.owed.filter((o) => String(o.vendor_id) === form.vendor_id));
const pick = (id: string) => {
    form.vendor_id = id;
    form.allocations = props.owed.filter((o) => String(o.vendor_id) === id).map((o) => ({ invoice_id: o.id, amount: '' }));
};
const total = computed(() => form.allocations.reduce((a, l) => a + Number(l.amount || 0), 0));
const save = () => form.transform((d) => ({ ...d, payment_method_id: d.payment_method_id || null, reference: d.reference || null, allocations: d.allocations.filter((l) => l.amount) }))
    .post('/purchasing/payments', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });

</script>

<template>
    <Head title="Vendor payments" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Vendor payments" description="Pay posted vendor invoices in full or in part. The withholding tax was already taken when the invoice was posted.">
            <Button v-if="can('purchasing.payments.create')" data-testid="new-payment" @click="open = true"><Plus /> Pay vendors</Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Voucher</th><th class="p-3">Vendor</th><th class="p-3">Date</th><th class="p-3">Reference</th><th class="p-3 text-right">Amount</th></tr></thead>
                <tbody>
                    <tr v-for="r in payments.data" :key="r.id" class="border-t" :data-testid="`payment-${r.number}`">
                        <td class="p-3 font-medium">{{ r.number }}</td><td class="p-3">{{ r.vendor }}</td><td class="p-3">{{ r.date }}</td><td class="p-3">{{ r.reference }}</td>
                        <td class="p-3 text-right tabular-nums">{{ money(r.amount) }}</td>
                    </tr>
                    <tr v-if="!payments.data.length"><td colspan="5" class="p-6 text-center text-muted-foreground">No vendor payments yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="payments" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Pay vendors</DialogTitle><DialogDescription>Type how much of each unpaid invoice you are paying now.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Vendor" for="r-cust"><NativeSelect id="r-cust" :model-value="form.vendor_id" :options="[{ value: '', label: 'Choose a vendor…' }, ...vendors.map((c) => ({ value: String(c.id), label: c.name }))]" @update:model-value="pick(String($event))" /></FormField>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Date" for="r-date"><Input id="r-date" v-model="form.payment_date" type="date" required /></FormField>
                        <FormField label="Method" for="r-method" :error="form.errors.payment_method_id"><NativeSelect id="r-method" v-model="form.payment_method_id" :options="[{ value: '', label: 'Cash on hand' }, ...methods.map((m) => ({ value: String(m.id), label: m.name }))]" /></FormField>
                    </div>
                    <FormField label="Reference (check or transfer number)" for="r-ref"><Input id="r-ref" v-model="form.reference" /></FormField>
                    <div v-for="(o, idx) in invoices" :key="o.id" class="grid grid-cols-[1fr_8rem] items-center gap-3 text-sm">
                        <label :for="`a-${o.id}`">{{ o.number }} <span class="text-muted-foreground">· payable {{ money(o.balance) }}, due {{ o.due ?? 'on receipt' }}</span></label>
                        <Input :id="`a-${o.id}`" v-model="form.allocations[idx].amount" type="number" step="0.01" min="0" :max="o.balance" />
                    </div>
                    <p v-if="form.errors.allocations" class="text-sm text-destructive" role="alert">{{ form.errors.allocations }}</p>
                    <p class="text-right text-sm">Payment total <b data-testid="payment-total">{{ money(total) }}</b></p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-payment">Record payment</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

    </div>
</template>
