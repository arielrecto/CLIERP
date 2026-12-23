<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { reactive } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Invoice = { id: number; invoice_no: string; vendor: string; po: string; date: string; due: string | null; status: string; subtotal: string; vat: string; total: string; ewt_rate: string; ewt: string; net: string; issues: string[]; journal: string | null; lines: { sku: string; quantity: string; unit_price: string; amount: string }[] };
defineProps<{ invoices: Paginated<Invoice> }>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));

const release = (i: Invoice) => router.post(`/purchasing/invoices/${i.id}/release`, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Purchase invoices" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase invoices" description="A vendor's bill is matched three ways against the order, what was accepted, and the agreed price. A match posts at once; a mismatch is held until someone with override rights releases it.">
            <Button v-if="can('purchasing.invoices.create')" as-child><Link href="/purchasing/invoices/create" data-testid="new-invoice"><Plus /> Record invoice</Link></Button>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[860px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Invoice</th><th class="p-3 font-medium">Vendor</th><th class="p-3 font-medium">Order</th><th class="p-3 font-medium">Due</th><th class="p-3 text-right font-medium">Total</th><th class="p-3 text-right font-medium">Withholding</th><th class="p-3 text-right font-medium">Net payable</th><th class="p-3 font-medium">Match</th><th class="p-3" /></tr></thead>
                <tbody>
                    <template v-for="i in invoices.data" :key="i.id">
                        <tr class="border-b" :data-testid="`inv-${i.invoice_no}`">
                            <td class="p-3 font-mono"><Link :href="`/purchasing/invoices/${i.id}`" class="hover:underline" data-testid="bill-link">{{ i.invoice_no }}</Link> <button type="button" class="text-xs text-muted-foreground hover:underline" :aria-expanded="expanded.has(i.id)" @click="toggle(i.id)">items</button></td>
                            <td class="p-3">{{ i.vendor }}</td><td class="p-3 font-mono">{{ i.po }}</td><td class="p-3">{{ i.due ?? '—' }}</td>
                            <td class="p-3 text-right tabular-nums">{{ money(i.total) }}</td><td class="p-3 text-right tabular-nums">{{ money(i.ewt) }}</td><td class="p-3 text-right tabular-nums">{{ money(i.net) }}</td>
                            <td class="p-3"><StatusPill :status="i.status === 'posted' ? 'active' : 'closed'" /><span class="ml-1 text-xs text-muted-foreground" :data-testid="`inv-status-${i.invoice_no}`">{{ i.status === 'posted' ? 'Matched' : 'On hold' }}</span></td>
                            <td class="p-3 text-right"><Button v-if="i.status === 'on_hold' && can('purchasing.invoices.override')" size="sm" variant="outline" :data-testid="`release-${i.invoice_no}`" @click="release(i)">Release</Button></td>
                        </tr>
                        <tr v-if="expanded.has(i.id)" class="border-b bg-muted/30"><td colspan="9" class="p-3 text-sm">
                            <ul v-if="i.issues.length" class="mb-2 list-disc pl-5 text-amber-700 dark:text-amber-300"><li v-for="(m, k) in i.issues" :key="k">{{ m }}</li></ul>
                            <p v-if="i.journal" class="mb-2 text-muted-foreground">Posted as journal <span class="font-mono">{{ i.journal }}</span></p>
                            <table class="w-full"><tbody><tr v-for="(l, k) in i.lines" :key="k"><td class="py-1 font-mono">{{ l.sku }}</td><td class="py-1 text-right tabular-nums">{{ num(l.quantity) }} × {{ money(l.unit_price) }}</td><td class="py-1 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody></table>
                            <p class="mt-2 text-right text-muted-foreground">Subtotal {{ money(i.subtotal) }} · VAT {{ money(i.vat) }} · Withholding {{ num(i.ewt_rate) }}% {{ money(i.ewt) }}</p>
                        </td></tr>
                    </template>
                    <tr v-if="!invoices.data.length"><td colspan="9" class="p-6 text-center text-muted-foreground">No vendor invoices yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="invoices" />
    </div>
</template>
