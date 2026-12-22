<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Line = { id: number; date: string; journal: string; memo: string | null; debit: string; credit: string };
const props = defineProps<{
    banks: { id: number; code: string; name: string }[]; account: { id: number; code: string; name: string } | null; as_of: string;
    position: { cleared: string; book: string; last: string | null; lines: Line[] } | null;
    history: { id: number; account: string; date: string; balance: string; cleared: number }[];
}>();
const { can } = usePermissions();
const money = (v: number | string) => formatMoney(Number(v));
const code = ref(props.account?.code ?? '');
const asOf = ref(props.as_of);
const show = () => router.get('/accounting/bank-reconciliation', { account: code.value, as_of: asOf.value }, { preserveState: false, replace: true });

const form = useForm({ account_id: props.account?.id ?? 0, statement_date: props.as_of, statement_balance: '', lines: [] as number[] });
const net = (l: Line) => Number(l.debit) - Number(l.credit);
const cleared = computed(() => Number(props.position?.cleared ?? 0) + (props.position?.lines ?? []).filter((l) => form.lines.includes(l.id)).reduce((a, l) => a + net(l), 0));
const difference = computed(() => Math.round((Number(form.statement_balance || 0) - cleared.value) * 100) / 100);
const toggleAll = (on: boolean) => { form.lines = on ? (props.position?.lines ?? []).map((l) => l.id) : []; };
const save = () => form.transform((d) => ({ ...d, statement_date: asOf.value })).post('/accounting/bank-reconciliation', { preserveScroll: true, onSuccess: () => { form.reset('statement_balance', 'lines'); } });
</script>

<template>
    <Head title="Bank reconciliation" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Bank reconciliation" description="Tick the deposits and payments that appear on the bank statement and enter its ending balance. You can finish when the difference is zero." />
        <p v-if="!banks.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground" data-testid="no-banks">There is no bank account yet. Add an account in the 1113x range, Cash in bank, on the chart of accounts.</p>
        <template v-else>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="show">
                <FormField label="Bank account" for="br-acct"><NativeSelect id="br-acct" v-model="code" :options="banks.map((b) => ({ value: b.code, label: `${b.code} · ${b.name}` }))" /></FormField>
                <FormField label="Statement date" for="br-date"><Input id="br-date" v-model="asOf" type="date" /></FormField>
                <Button type="submit" variant="outline" data-testid="show-bank">Show</Button>
            </form>

            <section v-if="position" class="grid gap-4">
                <p class="text-sm text-muted-foreground">Already reconciled: <b class="text-foreground">{{ money(position.cleared) }}</b> · Ledger balance: <b class="text-foreground">{{ money(position.book) }}</b><template v-if="position.last"> · Last reconciled to {{ position.last }}</template></p>
                <div class="overflow-x-auto rounded-2xl border bg-card">
                    <table class="w-full text-sm">
                        <thead class="text-left text-muted-foreground"><tr><th class="p-3"><input type="checkbox" aria-label="Tick all" :checked="position.lines.length > 0 && form.lines.length === position.lines.length" @change="toggleAll(($event.target as HTMLInputElement).checked)" /></th><th class="p-3">Date</th><th class="p-3">Journal</th><th class="p-3">Memo</th><th class="p-3 text-right">Deposits</th><th class="p-3 text-right">Payments</th></tr></thead>
                        <tbody>
                            <tr v-for="l in position.lines" :key="l.id" class="border-t" :data-testid="`line-${l.id}`">
                                <td class="p-3"><input v-model="form.lines" type="checkbox" :value="l.id" :aria-label="`Clear ${l.journal}`" /></td><td class="p-3">{{ l.date }}</td><td class="p-3">{{ l.journal }}</td><td class="p-3">{{ l.memo }}</td>
                                <td class="p-3 text-right tabular-nums">{{ Number(l.debit) ? money(l.debit) : '' }}</td><td class="p-3 text-right tabular-nums">{{ Number(l.credit) ? money(l.credit) : '' }}</td>
                            </tr>
                            <tr v-if="!position.lines.length"><td colspan="6" class="p-6 text-center text-muted-foreground">Nothing is waiting to be reconciled up to this date.</td></tr>
                        </tbody>
                    </table>
                </div>
                <form v-if="can('accounting.bank.reconcile')" class="flex flex-wrap items-end gap-4 rounded-2xl border bg-card p-4" @submit.prevent="save">
                    <FormField label="Statement ending balance" for="br-bal" :error="form.errors.statement_balance"><Input id="br-bal" v-model="form.statement_balance" type="number" step="0.01" required /></FormField>
                    <p class="pb-2 text-sm">Cleared <b data-testid="cleared-total">{{ money(cleared) }}</b> · Difference <b :class="difference === 0 ? 'text-primary' : 'text-destructive'" data-testid="difference">{{ money(difference) }}</b></p>
                    <Button type="submit" :disabled="form.processing || difference !== 0 || form.statement_balance === ''" data-testid="finish-reconciliation">Finish reconciliation</Button>
                </form>
            </section>
        </template>

        <section v-if="history.length" aria-labelledby="hist-title" class="grid gap-2">
            <h2 id="hist-title" class="font-heading text-base font-semibold">Past reconciliations</h2>
            <ul class="grid gap-1 text-sm"><li v-for="h in history" :key="h.id" class="flex justify-between rounded-xl border bg-card px-4 py-2"><span>{{ h.account }} · {{ h.date }} · {{ h.cleared }} lines</span><b class="tabular-nums">{{ money(h.balance) }}</b></li></ul>
        </section>
    </div>
</template>
