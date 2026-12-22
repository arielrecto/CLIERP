<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';

const props = defineProps<{
    asOf: string;
    trial: { rows: { code: string; name: string; debit: string; credit: string }[]; debit: string; credit: string };
    reconciliation: { stock: string; gl: string; difference: string; account: string } | null;
}>();
const asOf = ref(props.asOf);
const run = () => router.get('/accounting/trial-balance', { as_of: asOf.value }, { preserveState: true, replace: true });
const money = (v: string) => formatMoney(Number(v));
const balanced = () => props.trial.debit === props.trial.credit;
</script>

<template>
    <Head title="Trial balance" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Trial balance" description="Each account's net balance on its natural side. Total debits must equal total credits." />
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="run">
            <FormField label="As of" for="tb-date"><Input id="tb-date" v-model="asOf" type="date" /></FormField>
            <Button type="submit" data-testid="show-trial">Show</Button>
        </form>

        <section v-if="reconciliation" class="rounded-2xl border bg-card p-4 text-sm" data-testid="reconciliation" aria-labelledby="rec-title">
            <h2 id="rec-title" class="font-semibold">Inventory-to-GL reconciliation</h2>
            <p class="mt-1">Stock ledger {{ money(reconciliation.stock) }} · GL {{ reconciliation.account }} {{ money(reconciliation.gl) }} ·
                <strong :class="Number(reconciliation.difference) === 0 ? 'text-primary' : 'text-red-600'">{{ Number(reconciliation.difference) === 0 ? 'Reconciled' : `Difference ${money(reconciliation.difference)}` }}</strong></p>
            <p v-if="Number(reconciliation.difference) !== 0" class="mt-1 text-muted-foreground">Receipts and issues post when Purchasing and Sales create them. Until those documents exist, only opening stock and adjustments reach the ledger.</p>
        </section>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[560px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Code</th><th class="p-3 font-medium">Account</th><th class="p-3 text-right font-medium">Debit</th><th class="p-3 text-right font-medium">Credit</th></tr></thead>
                <tbody>
                    <tr v-for="r in trial.rows" :key="r.code" class="border-b"><td class="p-3 font-mono">{{ r.code }}</td><td class="p-3">{{ r.name }}</td><td class="p-3 text-right tabular-nums">{{ Number(r.debit) ? money(r.debit) : '' }}</td><td class="p-3 text-right tabular-nums">{{ Number(r.credit) ? money(r.credit) : '' }}</td></tr>
                    <tr v-if="!trial.rows.length"><td colspan="4" class="p-6 text-center text-muted-foreground">Nothing has been posted yet.</td></tr>
                </tbody>
                <tfoot class="font-semibold"><tr><td class="p-3" colspan="2">Total <span class="ml-2 text-xs font-normal" :class="balanced() ? 'text-primary' : 'text-red-600'" data-testid="tb-status">{{ balanced() ? 'In balance' : 'OUT OF BALANCE' }}</span></td><td class="p-3 text-right tabular-nums" data-testid="tb-debit">{{ money(trial.debit) }}</td><td class="p-3 text-right tabular-nums" data-testid="tb-credit">{{ money(trial.credit) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
</template>
