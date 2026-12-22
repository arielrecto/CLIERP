<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';

type Row = { code: string; name: string; amount: string };
type Flow = { label: string; amount: string };
const props = defineProps<{
    tab: string; from: string; to: string;
    profitLoss: { revenue: Row[]; cost: Row[]; expenses: Row[]; other: Row[]; totals: Record<'revenue' | 'cost' | 'gross' | 'expenses' | 'other' | 'net', string> } | null;
    balanceSheet: { assets: Row[]; liabilities: Row[]; equity: Row[]; totals: { assets: string; liabilities: string; equity: string; earnings: string; balanced: boolean } } | null;
    cashFlow: { net: string; operating: Flow[]; investing: Flow[]; financing: Flow[]; totals: { operating: string; investing: string; financing: string; change: string; cash_change: string; agrees: boolean } } | null;
}>();
const tabs = [{ key: 'profit-loss', label: 'Profit and loss' }, { key: 'balance-sheet', label: 'Balance sheet' }, { key: 'cash-flow', label: 'Cash flow' }];
const from = ref(props.from);
const to = ref(props.to);
const href = (tab: string) => `/accounting/statements?tab=${tab}&from=${from.value}&to=${to.value}`;
const run = () => router.get('/accounting/statements', { tab: props.tab, from: from.value, to: to.value }, { preserveState: true, replace: true });
const money = (v: string | number) => formatMoney(Number(v));
</script>

<template>
    <Head title="Financial statements" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Financial statements" description="Read straight from the general ledger. Have your accountant review them before they are used for filing or audit." />
        <nav class="flex flex-wrap gap-1.5" aria-label="Statement">
            <Link v-for="t in tabs" :key="t.key" :href="href(t.key)" class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm" :class="tab === t.key ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent'" :aria-current="tab === t.key ? 'page' : undefined">{{ t.label }}</Link>
        </nav>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="run">
            <FormField v-if="tab !== 'balance-sheet'" label="From" for="st-from"><Input id="st-from" v-model="from" type="date" /></FormField>
            <FormField :label="tab === 'balance-sheet' ? 'As of' : 'To'" for="st-to"><Input id="st-to" v-model="to" type="date" /></FormField>
            <Button type="submit" data-testid="show-statement">Show</Button>
        </form>

        <section v-if="profitLoss" class="grid gap-4 rounded-2xl border bg-card p-4 text-sm" data-testid="profit-loss">
            <template v-for="g in [{ t: 'Revenue', r: profitLoss.revenue, k: 'revenue' }, { t: 'Cost of sales and services', r: profitLoss.cost, k: 'cost' }]" :key="g.k">
                <h2 class="font-heading font-semibold">{{ g.t }}</h2>
                <p v-for="r in g.r" :key="r.code" class="flex justify-between"><span>{{ r.code }} · {{ r.name }}</span><span class="tabular-nums">{{ money(r.amount) }}</span></p>
                <p class="flex justify-between border-t pt-1 font-semibold"><span>Total {{ g.t.toLowerCase() }}</span><span class="tabular-nums">{{ money(profitLoss.totals[g.k as 'revenue' | 'cost']) }}</span></p>
            </template>
            <p class="flex justify-between text-base font-semibold"><span>Gross profit</span><span class="tabular-nums" data-testid="gross">{{ money(profitLoss.totals.gross) }}</span></p>
            <h2 class="font-heading font-semibold">Expenses</h2>
            <p v-for="r in profitLoss.expenses" :key="r.code" class="flex justify-between"><span>{{ r.code }} · {{ r.name }}</span><span class="tabular-nums">{{ money(r.amount) }}</span></p>
            <p class="flex justify-between border-t pt-1 font-semibold"><span>Total expenses</span><span class="tabular-nums">{{ money(profitLoss.totals.expenses) }}</span></p>
            <template v-if="profitLoss.other.length">
                <h2 class="font-heading font-semibold">Other income and charges</h2>
                <p v-for="r in profitLoss.other" :key="r.code" class="flex justify-between"><span>{{ r.code }} · {{ r.name }}</span><span class="tabular-nums">{{ money(r.amount) }}</span></p>
            </template>
            <p class="flex justify-between border-t pt-2 text-base font-semibold"><span>Net surplus (loss)</span><span class="tabular-nums" data-testid="net">{{ money(profitLoss.totals.net) }}</span></p>
        </section>

        <section v-if="balanceSheet" class="grid gap-4 rounded-2xl border bg-card p-4 text-sm" data-testid="balance-sheet">
            <template v-for="g in [{ t: 'Assets', r: balanceSheet.assets, k: 'assets' }, { t: 'Liabilities', r: balanceSheet.liabilities, k: 'liabilities' }, { t: 'Equity', r: balanceSheet.equity, k: 'equity' }]" :key="g.k">
                <h2 class="font-heading font-semibold">{{ g.t }}</h2>
                <p v-for="r in g.r" :key="r.code" class="flex justify-between"><span>{{ r.code }} · {{ r.name }}</span><span class="tabular-nums">{{ money(r.amount) }}</span></p>
                <p v-if="g.k === 'equity'" class="flex justify-between"><span>Current surplus not yet closed</span><span class="tabular-nums">{{ money(balanceSheet.totals.earnings) }}</span></p>
                <p class="flex justify-between border-t pt-1 font-semibold"><span>Total {{ g.t.toLowerCase() }}</span><span class="tabular-nums" :data-testid="`total-${g.k}`">{{ money(balanceSheet.totals[g.k as 'assets' | 'liabilities' | 'equity']) }}</span></p>
            </template>
            <p :class="balanceSheet.totals.balanced ? 'text-primary' : 'text-destructive'" role="status" data-testid="balanced">{{ balanceSheet.totals.balanced ? 'Assets equal liabilities plus equity.' : 'Assets do not equal liabilities plus equity. Check the ledger.' }}</p>
        </section>

        <section v-if="cashFlow" class="grid gap-4 rounded-2xl border bg-card p-4 text-sm" data-testid="cash-flow">
            <p class="flex justify-between font-semibold"><span>Net surplus (loss)</span><span class="tabular-nums">{{ money(cashFlow.net) }}</span></p>
            <template v-for="g in [{ t: 'Operating activities', r: cashFlow.operating, k: 'operating' }, { t: 'Investing activities', r: cashFlow.investing, k: 'investing' }, { t: 'Financing activities', r: cashFlow.financing, k: 'financing' }]" :key="g.k">
                <h2 class="font-heading font-semibold">{{ g.t }}</h2>
                <p v-for="(r, i) in g.r" :key="i" class="flex justify-between"><span>{{ r.label }}</span><span class="tabular-nums">{{ money(r.amount) }}</span></p>
                <p class="flex justify-between border-t pt-1 font-semibold"><span>Cash from {{ g.t.toLowerCase() }}</span><span class="tabular-nums">{{ money(cashFlow.totals[g.k as 'operating' | 'investing' | 'financing']) }}</span></p>
            </template>
            <p class="flex justify-between text-base font-semibold"><span>Net change in cash</span><span class="tabular-nums" data-testid="cash-change">{{ money(cashFlow.totals.change) }}</span></p>
            <p :class="cashFlow.totals.agrees ? 'text-primary' : 'text-destructive'" role="status" data-testid="cash-agrees">{{ cashFlow.totals.agrees ? 'Agrees with the change in cash and bank accounts.' : `Does not agree with the change in cash and bank accounts (${money(cashFlow.totals.cash_change)}).` }}</p>
        </section>
    </div>
</template>
