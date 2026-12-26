<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Input } from '@/components/ui/input';
import { label } from '@/lib/format';
import { matchesSearch } from '@/lib/search';

/**
 * Every line on its way in or out of stock. Incoming: open purchase orders not yet received. Outgoing:
 * deliveries that hold stock. Each row opens its document.
 */
type Row = {
    sku: string | null; name: string | null; unit: string | null; quantity: string; reference: string; party: string | null; href: string;
    expected?: string | null; late?: boolean; scheduled?: string | null; status?: string; warehouse?: string | null;
};
const props = defineProps<{ kind: 'incoming' | 'outgoing'; rows: Row[] }>();
// Outgoing stock is held by deliveries, or by approved sales orders when Logistics is off.
const isOrder = (r: Row) => r.href.startsWith('/sales/');
const incoming = computed(() => props.kind === 'incoming');
const q = ref('');
const filter = ref('');
const filters = computed(() => incoming.value
    ? [{ value: '', label: 'All' }, { value: 'late', label: 'Late' }, { value: 'on_time', label: 'On time or no date' }]
    : [{ value: '', label: 'All statuses' }, ...[...new Set(props.rows.map((r) => r.status ?? ''))].filter(Boolean).map((s) => ({ value: s, label: label(s) }))]);
const shown = computed(() => props.rows.filter((r) => matchesSearch(q.value, r.sku, r.name, r.reference, r.party, r.warehouse)
    && (!filter.value || (incoming.value ? (filter.value === 'late') === Boolean(r.late) : r.status === filter.value))));
const documents = computed(() => new Set(shown.value.map((r) => r.reference)).size);
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
</script>

<template>
    <Head :title="incoming ? 'Incoming stock' : 'Outgoing stock'" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <nav class="text-sm text-muted-foreground"><Link href="/inventory" class="underline underline-offset-2 hover:text-foreground">Inventory</Link> / {{ incoming ? 'Incoming' : 'Outgoing' }}</nav>
        <PageHeader
            :title="incoming ? 'Incoming' : 'Outgoing'"
            :description="incoming ? 'Goods on approved purchase orders that have not been received yet.' : 'Stock set aside by approved sales orders and by deliveries that are ready, loading or on the road.'"
        >
            <Link :href="incoming ? '/inventory/outgoing' : '/inventory/incoming'" class="text-sm font-medium text-primary hover:underline" data-testid="flow-switch">{{ incoming ? 'See outgoing' : 'See incoming' }}</Link>
        </PageHeader>
        <div class="flex flex-wrap items-center gap-2">
            <Input v-model="q" class="max-w-xs" placeholder="Search item, document or party" aria-label="Search" data-testid="flow-search" />
            <div class="w-48"><NativeSelect v-model="filter" :aria-label="incoming ? 'Due' : 'Status'" :options="filters" data-testid="flow-filter" /></div>
            <span class="text-sm text-muted-foreground">{{ shown.length }} line{{ shown.length === 1 ? '' : 's' }} on {{ documents }} {{ incoming ? 'order' : 'document' }}{{ documents === 1 ? '' : 's' }}</span>
        </div>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[760px] text-sm" :data-testid="`${kind}-table`">
                <thead class="border-b text-left text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">{{ incoming ? 'Purchase order' : 'Document' }}</th>
                        <th class="p-3 font-medium">Item</th>
                        <th class="p-3 font-medium">{{ incoming ? 'Vendor' : 'Customer' }}</th>
                        <th v-if="!incoming" class="p-3 font-medium">Warehouse</th>
                        <th class="p-3 font-medium">{{ incoming ? 'Expected' : 'Scheduled' }}</th>
                        <th v-if="!incoming" class="p-3 font-medium">Status</th>
                        <th class="p-3 text-right font-medium">Quantity</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(r, i) in shown" :key="i" class="border-b last:border-0 hover:bg-muted/40" :data-testid="`flow-row-${i + 1}`">
                        <td class="p-3"><Link :href="r.href" class="font-mono text-primary hover:underline">{{ r.reference }}</Link><span v-if="!incoming" class="block text-xs text-muted-foreground">{{ isOrder(r) ? 'Sales order' : 'Delivery' }}</span></td>
                        <td class="p-3"><span class="font-medium">{{ r.name }}</span><span class="block font-mono text-xs text-muted-foreground">{{ r.sku }}</span></td>
                        <td class="p-3">{{ r.party ?? '—' }}</td>
                        <td v-if="!incoming" class="p-3">{{ r.warehouse ?? '—' }}</td>
                        <td class="p-3">
                            <template v-if="incoming">{{ r.expected ?? 'No date' }}<span v-if="r.late" class="ml-2 text-xs font-medium text-red-600">Late</span></template>
                            <template v-else>{{ r.scheduled ?? '—' }}</template>
                        </td>
                        <td v-if="!incoming" class="p-3"><StatusPill v-if="r.status" :status="r.status" /></td>
                        <td class="p-3 text-right tabular-nums">{{ qty(r.quantity) }} {{ r.unit }}</td>
                    </tr>
                    <tr v-if="!shown.length">
                        <td :colspan="incoming ? 5 : 7" class="p-6 text-center text-muted-foreground">
                            {{ rows.length ? 'No line matches.' : (incoming ? 'Nothing is on order.' : 'No stock is reserved.') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
