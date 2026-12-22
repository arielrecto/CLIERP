<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';

type Row = { id: number; date: string; number: string | null; memo: string | null; debit: string; credit: string; balance: string };
const props = defineProps<{
    accounts: { code: string; name: string }[];
    filters: { account: string | null; from: string | null; to: string | null };
    account: { code: string; name: string; normal_balance: string } | null;
    ledger: { opening: string; closing: string; debits: string; credits: string; rows: Row[] } | null;
}>();
const f = reactive({ account: props.filters.account ?? '', from: props.filters.from ?? '', to: props.filters.to ?? '' });
const run = () => router.get('/accounting/ledger', { account: f.account || undefined, from: f.from || undefined, to: f.to || undefined }, { preserveState: true, replace: true });
const money = (v: string) => formatMoney(Number(v));
</script>

<template>
    <Head title="Account ledger" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Account ledger" description="Every journal line for one account, with a running balance on the account's normal side." />
        <form class="grid items-end gap-3 sm:grid-cols-4" @submit.prevent="run">
            <FormField label="Account" for="l-account"><NativeSelect id="l-account" v-model="f.account" :options="accounts.map((a) => ({ value: a.code, label: `${a.code} · ${a.name}` }))" /></FormField>
            <FormField label="From" for="l-from"><Input id="l-from" v-model="f.from" type="date" /></FormField>
            <FormField label="To" for="l-to"><Input id="l-to" v-model="f.to" type="date" /></FormField>
            <Button type="submit" data-testid="show-ledger">Show</Button>
        </form>

        <template v-if="account && ledger">
            <dl class="grid gap-3 text-sm sm:grid-cols-4">
                <div class="rounded-2xl border bg-card p-4"><dt class="text-muted-foreground">Opening ({{ account.normal_balance }} side)</dt><dd class="text-lg font-semibold tabular-nums">{{ money(ledger.opening) }}</dd></div>
                <div class="rounded-2xl border bg-card p-4"><dt class="text-muted-foreground">Debits</dt><dd class="text-lg font-semibold tabular-nums">{{ money(ledger.debits) }}</dd></div>
                <div class="rounded-2xl border bg-card p-4"><dt class="text-muted-foreground">Credits</dt><dd class="text-lg font-semibold tabular-nums">{{ money(ledger.credits) }}</dd></div>
                <div class="rounded-2xl border bg-card p-4"><dt class="text-muted-foreground">Closing balance</dt><dd class="text-lg font-semibold tabular-nums" data-testid="ledger-closing">{{ money(ledger.closing) }}</dd></div>
            </dl>
            <div class="overflow-x-auto rounded-2xl border bg-card">
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Date</th><th class="p-3 font-medium">Journal</th><th class="p-3 font-medium">Description</th><th class="p-3 text-right font-medium">Debit</th><th class="p-3 text-right font-medium">Credit</th><th class="p-3 text-right font-medium">Balance</th></tr></thead>
                    <tbody>
                        <tr v-for="r in ledger.rows" :key="r.id" class="border-b last:border-0">
                            <td class="p-3">{{ r.date }}</td><td class="p-3 font-mono">{{ r.number }}</td><td class="p-3">{{ r.memo }}</td>
                            <td class="p-3 text-right tabular-nums">{{ Number(r.debit) ? money(r.debit) : '' }}</td><td class="p-3 text-right tabular-nums">{{ Number(r.credit) ? money(r.credit) : '' }}</td>
                            <td class="p-3 text-right tabular-nums">{{ money(r.balance) }}</td>
                        </tr>
                        <tr v-if="!ledger.rows.length"><td colspan="6" class="p-6 text-center text-muted-foreground">No postings in this range.</td></tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
