<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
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
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Row = { id: number; person: string; month: string; net_sales: string; units: string; amount: string; status: string; lines: number; journal: string | null; paid_on: string | null };
const props = defineProps<{ commissions: Paginated<Row>; people: { id: number; name: string }[]; today: string }>();
const { can } = usePermissions();
const form = useForm({ salesperson_id: String(props.people[0]?.id ?? ''), month: props.today.slice(0, 7) });
const generate = () => form.post('/sales/commissions', { preserveScroll: true });
const approve = (c: Row) => router.post(`/sales/commissions/${c.id}/approve`, {}, { preserveScroll: true });
const paying = ref<Row | null>(null);
const pay = useForm({ paid_on: props.today, account: '11110' });
const savePay = () => { if (paying.value) pay.post(`/sales/commissions/${paying.value.id}/pay`, { preserveScroll: true, onSuccess: () => { paying.value = null; } }); };
</script>

<template>
    <Head title="Commissions" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Commissions" description="Earned on invoiced sales less credit notes, and released once the customer has paid the invoice. The sales manager approves each month before it is paid." />
        <form v-if="can('sales.commissions.generate')" class="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4" @submit.prevent="generate">
            <FormField label="Salesperson" for="cm-person" :error="form.errors.salesperson_id"><NativeSelect id="cm-person" v-model="form.salesperson_id" :options="people.map((p) => ({ value: String(p.id), label: p.name }))" /></FormField>
            <FormField label="Month" for="cm-month"><Input id="cm-month" v-model="form.month" type="month" /></FormField>
            <Button type="submit" :disabled="form.processing || !people.length" data-testid="generate-commission">Work out commission</Button>
        </form>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Month</th><th class="p-3">Salesperson</th><th class="p-3 text-right">Net sales</th><th class="p-3 text-right">Units</th><th class="p-3 text-right">Commission</th><th class="p-3">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="c in commissions.data" :key="c.id" class="border-t" :data-testid="`commission-${c.person}-${c.month}`">
                        <td class="p-3">{{ c.month }}</td><td class="p-3 font-medium">{{ c.person }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(c.net_sales)) }}</td><td class="p-3 text-right tabular-nums">{{ Number(c.units) }}</td>
                        <td class="p-3 text-right font-semibold tabular-nums">{{ formatMoney(Number(c.amount)) }}</td><td class="p-3"><StatusPill :status="c.status" /></td>
                        <td class="p-3 text-right"><div class="flex justify-end gap-2">
                            <Button v-if="c.status === 'draft' && can('sales.commissions.approve')" size="sm" :data-testid="`approve-${c.person}-${c.month}`" @click="approve(c)">Approve</Button>
                            <Button v-if="c.status === 'approved' && can('sales.commissions.pay')" size="sm" variant="outline" :data-testid="`pay-${c.person}-${c.month}`" @click="paying = c">Pay</Button>
                        </div></td>
                    </tr>
                    <tr v-if="!commissions.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No commissions worked out yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="commissions" />
        <p v-if="$page.props.errors?.document" class="text-sm text-destructive" role="alert">{{ $page.props.errors.document }}</p>

        <Dialog :open="paying !== null" @update:open="(v) => { if (!v) paying = null; }">
            <DialogContent v-if="paying" class="sm:max-w-md">
                <DialogHeader><DialogTitle>Pay {{ paying.person }}</DialogTitle><DialogDescription>{{ formatMoney(Number(paying.amount)) }} for {{ paying.month }}.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="savePay">
                    <FormField label="Pay from account" for="py-acct" :error="pay.errors.account"><Input id="py-acct" v-model="pay.account" required pattern="\d{5}" /></FormField>
                    <FormField label="Date" for="py-date"><Input id="py-date" v-model="pay.paid_on" type="date" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="paying = null">Cancel</Button><Button type="submit" :disabled="pay.processing" data-testid="save-pay">Pay</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
