<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { sku: string | null; name: string | null; unit: string | null; quantity: string; free: string; price: string; amount: string; rule: string | null; delivered: string };
type Order = { id: number; number: string; customer: string | null; date: string; delivery_date: string | null; status: string; warehouse: string | null; address: string | null; notes: string | null; from_quote: boolean; subtotal: string; tax: string; total: string; lines: Line[] };
const props = defineProps<{
    filters: { status: string }; statuses: string[]; orders: Paginated<Order>; viaLogistics: boolean;
}>();
const { can } = usePermissions();
const status = ref(props.filters.status);
const run = () => router.get('/sales/orders', status.value ? { status: status.value } : {}, { preserveState: true, replace: true });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const act = (o: Order, a: string) => router.post(`/sales/orders/${o.id}/${a}`, {}, { preserveScroll: true });
const left = (o: Order) => o.lines.some((l) => Number(l.delivered) < Number(l.quantity) + Number(l.free) - 1e-9);
</script>

<template>
    <Head title="Sales orders" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Sales orders" description="Approving an order checks credit and stock, then sets the stock aside. Deliveries are made in Logistics, or straight from here when Logistics is off.">
            <Button v-if="can('sales.orders.create')" as-child><Link href="/sales/orders/create" data-testid="new-order"><Plus /> New sales order</Link></Button>
        </PageHeader>
        <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" @update:model-value="run" />

        <div class="grid gap-3">
            <article v-for="o in orders.data" :key="o.id" class="min-w-0 rounded-2xl border bg-card p-4" :data-testid="`order-${o.number}`">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h3 class="font-heading text-base font-semibold"><Link :href="`/sales/orders/${o.id}`" class="hover:underline" data-testid="order-link">{{ o.number }}</Link> <span class="font-normal text-muted-foreground">· {{ o.customer }}</span></h3><p class="text-sm text-muted-foreground">{{ o.date }}{{ o.delivery_date ? `, deliver by ${o.delivery_date}` : '' }}{{ o.warehouse ? ` · from ${o.warehouse}` : '' }}{{ o.from_quote ? ' · from a quotation' : '' }}</p></div>
                    <div class="flex items-center gap-3"><b class="tabular-nums">{{ formatMoney(Number(o.total)) }}</b><StatusPill :status="o.status" /></div>
                </div>
                <ul class="mt-3 grid gap-1 text-sm">
                    <li v-for="(l, i) in o.lines" :key="i" class="flex justify-between gap-3"><span>{{ l.name }} × {{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span><span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></span><span class="tabular-nums">{{ formatMoney(Number(l.amount)) }}</span></li>
                </ul>
                <p class="mt-2 text-right text-xs text-muted-foreground">Subtotal {{ formatMoney(Number(o.subtotal)) }} · VAT {{ formatMoney(Number(o.tax)) }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Button v-if="o.status === 'draft' && can('sales.orders.approve')" size="sm" :data-testid="`approve-${o.number}`" @click="act(o, 'approve')">Approve</Button>
                    <Button v-if="['approved', 'partially_delivered'].includes(o.status) && left(o) && viaLogistics && can('sales.orders.deliver')" size="sm" :data-testid="`send-${o.number}`" @click="act(o, 'send')">Send to Logistics</Button>
                    <Button v-if="['approved', 'partially_delivered'].includes(o.status) && left(o) && !viaLogistics && can('sales.orders.deliver')" size="sm" :data-testid="`deliver-${o.number}`" @click="act(o, 'deliver')">Deliver now</Button>
                    <Button v-if="['draft', 'approved'].includes(o.status) && can('sales.orders.create')" size="sm" variant="ghost" :data-testid="`cancel-${o.number}`" @click="act(o, 'cancel')">Cancel</Button>
                </div>
            </article>
            <p v-if="!orders.data.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No sales orders yet.</p>
        </div>
        <Pagination :page="orders" />
        <p v-if="$page.props.errors?.document" class="text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>
    </div>
</template>
