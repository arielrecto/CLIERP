<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';

type Entry = { date: string; document: string; number: string; party: string; tin: string | null; base: string; vat: string; total: string };
const props = defineProps<{
    tab: string; from: string; to: string;
    vat: { sales: string; output_vat: string; purchases: string; input_vat: string; payable: string; gl_output: string; gl_input: string; output_difference: string; input_difference: string; agrees: boolean } | null;
    list: { rows: Entry[]; base: string; vat: string; total: string } | null;
    certificates: { vendor: string; tin: string | null; atc: string; base: string; withheld: string; invoices: number }[] | null;
}>();
const tabs = [{ key: 'vat', label: 'VAT return' }, { key: 'sales', label: 'Sales list' }, { key: 'purchases', label: 'Purchases list' }, { key: '2307', label: 'Form 2307' }];
const from = ref(props.from);
const to = ref(props.to);
const href = (tab: string) => `/tax/reports?tab=${tab}&from=${from.value}&to=${to.value}`;
const run = () => router.get('/tax/reports', { tab: props.tab, from: from.value, to: to.value }, { preserveState: true, replace: true });
const money = (v: string | number) => formatMoney(Number(v));
</script>

<template>
    <Head title="Tax reports" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Tax reports" description="Built from posted invoices, credit notes and returns, and checked against the general ledger. Confirm rates and forms with the BIR before filing." />
        <nav class="flex flex-wrap gap-1.5" aria-label="Report">
            <Link v-for="t in tabs" :key="t.key" :href="href(t.key)" class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm" :class="tab === t.key ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent'" :aria-current="tab === t.key ? 'page' : undefined">{{ t.label }}</Link>
        </nav>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="run">
            <FormField label="From" for="tr-from"><Input id="tr-from" v-model="from" type="date" /></FormField>
            <FormField label="To" for="tr-to"><Input id="tr-to" v-model="to" type="date" /></FormField>
            <Button type="submit" data-testid="show-report">Show</Button>
        </form>

        <section v-if="vat" class="grid gap-3 rounded-2xl border bg-card p-4 text-sm" data-testid="vat-return">
            <p class="flex justify-between"><span>Sales (VAT-exclusive)</span><span class="tabular-nums">{{ money(vat.sales) }}</span></p>
            <p class="flex justify-between"><span>Output VAT</span><b class="tabular-nums" data-testid="output-vat">{{ money(vat.output_vat) }}</b></p>
            <p class="flex justify-between"><span>Purchases (VAT-exclusive)</span><span class="tabular-nums">{{ money(vat.purchases) }}</span></p>
            <p class="flex justify-between"><span>Input VAT</span><b class="tabular-nums" data-testid="input-vat">{{ money(vat.input_vat) }}</b></p>
            <p class="flex justify-between border-t pt-2 text-base font-semibold"><span>{{ Number(vat.payable) >= 0 ? 'VAT payable' : 'Excess input VAT' }}</span><span class="tabular-nums" data-testid="vat-payable">{{ money(Math.abs(Number(vat.payable))) }}</span></p>
            <div class="rounded-xl border p-3" data-testid="gl-check">
                <h2 class="font-heading font-semibold">Check against the general ledger</h2>
                <p class="flex justify-between"><span>Output tax booked in 21350</span><span class="tabular-nums">{{ money(vat.gl_output) }}</span></p>
                <p class="flex justify-between"><span>Input tax booked in 12110</span><span class="tabular-nums">{{ money(vat.gl_input) }}</span></p>
                <p :class="vat.agrees ? 'text-primary' : 'text-destructive'" role="status" data-testid="vat-agrees">{{ vat.agrees ? 'The report agrees with the ledger.' : `Does not agree: output differs by ${money(vat.output_difference)}, input by ${money(vat.input_difference)}. Resolve before filing.` }}</p>
            </div>
        </section>

        <div v-if="list" class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm" :data-testid="`list-${tab}`">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Date</th><th class="p-3">Document</th><th class="p-3">{{ tab === 'sales' ? 'Customer' : 'Vendor' }}</th><th class="p-3">TIN</th><th class="p-3 text-right">Amount (ex VAT)</th><th class="p-3 text-right">VAT</th><th class="p-3 text-right">Total</th></tr></thead>
                <tbody>
                    <tr v-for="r in list.rows" :key="r.document + r.number" class="border-t"><td class="p-3">{{ r.date }}</td><td class="p-3">{{ r.document }} {{ r.number }}</td><td class="p-3">{{ r.party }}</td><td class="p-3">{{ r.tin ?? 'No TIN' }}</td><td class="p-3 text-right tabular-nums">{{ money(r.base) }}</td><td class="p-3 text-right tabular-nums">{{ money(r.vat) }}</td><td class="p-3 text-right tabular-nums">{{ money(r.total) }}</td></tr>
                    <tr v-if="!list.rows.length"><td colspan="7" class="p-6 text-center text-muted-foreground">Nothing in this period.</td></tr>
                </tbody>
                <tfoot><tr class="border-t font-semibold"><td class="p-3" colspan="4">Total</td><td class="p-3 text-right tabular-nums">{{ money(list.base) }}</td><td class="p-3 text-right tabular-nums" data-testid="list-vat">{{ money(list.vat) }}</td><td class="p-3 text-right tabular-nums">{{ money(list.total) }}</td></tr></tfoot>
            </table>
        </div>

        <div v-if="certificates" class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm" data-testid="list-2307">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Vendor</th><th class="p-3">TIN</th><th class="p-3">ATC</th><th class="p-3 text-right">Invoices</th><th class="p-3 text-right">Income paid (ex VAT)</th><th class="p-3 text-right">Tax withheld</th></tr></thead>
                <tbody>
                    <tr v-for="c in certificates" :key="c.vendor + c.atc" class="border-t" :data-testid="`cert-${c.vendor}`"><td class="p-3">{{ c.vendor }}</td><td class="p-3">{{ c.tin ?? 'No TIN' }}</td><td class="p-3">{{ c.atc }}</td><td class="p-3 text-right">{{ c.invoices }}</td><td class="p-3 text-right tabular-nums">{{ money(c.base) }}</td><td class="p-3 text-right tabular-nums">{{ money(c.withheld) }}</td></tr>
                    <tr v-if="!certificates.length"><td colspan="6" class="p-6 text-center text-muted-foreground">No tax was withheld in this period.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
