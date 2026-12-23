<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, Store, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Invoice = {
    id: number; invoice_no: string; vendor: string; vendor_id: number; order: { id: number; number: string } | null; date: string; due: string | null; status: string; subtotal: string; vat: string;
    total: string; ewt_rate: string; ewt: string; net: string; paid: string; balance: string; issues: string[]; journal: string | null;
    lines: { sku: string; name: string; quantity: string; unit_price: string; amount: string }[]; payments: { number: string; date: string | null; amount: string }[];
};
const props = defineProps<{ invoice: Invoice }>();
const { can } = usePermissions();
const i = computed(() => props.invoice);
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }, { key: 'payments', label: 'Payments' }];
const tab = ref('details');
const release = () => router.post(`/purchasing/invoices/${i.value.id}/release`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="i.invoice_no" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="i.invoice_no" :initials="i.vendor.slice(0, 2)" tone="sage" :tabs="tabs">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/invoices" class="underline">Purchase invoices</Link> / {{ i.invoice_no }}</p></template>
            <template #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${i.vendor_id}`" class="underline">{{ i.vendor }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ i.date }}<template v-if="i.due"> · due {{ i.due }}</template></RecordLine>
                <RecordLine :icon="Wallet">{{ money(i.total) }} · <b>net payable {{ money(i.net) }}</b></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="i.status === 'posted' ? 'active' : 'closed'" /><span class="text-sm text-muted-foreground" data-testid="bill-status">{{ i.status === 'posted' ? 'Matched' : 'On hold' }}</span>
                <Button v-if="i.status === 'on_hold' && can('purchasing.invoices.override')" size="sm" variant="outline" data-testid="release-bill" @click="release">Release</Button>
            </template>

            <template v-if="tab === 'details'">
                <RecordSection v-if="i.issues.length" title="Why it is on hold">
                    <ul class="list-disc pl-5 text-sm text-amber-700 dark:text-amber-300"><li v-for="(m, k) in i.issues" :key="k">{{ m }}</li></ul>
                </RecordSection>
                <RecordSection title="Invoice">
                    <RecordField :model-value="i.vendor" label="Vendor" readonly />
                    <RecordField :model-value="i.date" label="Invoice date" readonly />
                    <RecordField :model-value="i.due ?? '—'" label="Due date" readonly />
                    <RecordField v-if="i.journal" :model-value="i.journal" label="Journal entry" readonly />
                </RecordSection>
                <RecordSection v-if="i.order" title="Purchase order"><p class="text-sm">Billed against <Link :href="`/purchasing/orders/${i.order.id}`" class="underline" data-testid="order-link">{{ i.order.number }}</Link>.</p></RecordSection>
                <RecordSection title="Amounts">
                    <RecordField :model-value="money(i.subtotal)" label="Subtotal" readonly />
                    <RecordField :model-value="money(i.vat)" label="VAT" readonly />
                    <RecordField :model-value="money(i.total)" label="Total" readonly />
                    <RecordField :model-value="`${num(i.ewt_rate)}% · ${money(i.ewt)}`" label="Withholding (EWT)" readonly />
                    <RecordField :model-value="money(i.net)" label="Net payable" readonly />
                    <RecordField :model-value="money(i.paid)" label="Paid" readonly />
                    <RecordField :model-value="money(i.balance)" label="Still owed" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, k) in i.lines" :key="k" class="border-t"><td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-2 text-right tabular-nums">{{ num(l.quantity) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
            </RecordSection>

            <RecordSection v-else title="Payments made">
                <p v-if="!i.payments.length" class="text-sm text-muted-foreground">Not paid yet.</p>
                <ul class="grid gap-1 text-sm"><li v-for="(p, k) in i.payments" :key="k" class="flex gap-4"><span class="font-mono">{{ p.number }}</span><span>{{ p.date }}</span><span class="tabular-nums">{{ money(p.amount) }}</span></li></ul>
            </RecordSection>
        </RecordSheet>
    </div>
</template>
