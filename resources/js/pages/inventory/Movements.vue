<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Move = { id: number; date: string; type: string; reason: string | null; reference: string; sku: string; name: string; unit: string | null; warehouse: string; quantity: string; unit_cost: string; value: string; balance_quantity: string; note: string | null };
const props = defineProps<{ filters: { q: string; type: string | null; warehouse: number | null }; types: string[]; warehouses: { id: number; code: string; name: string }[]; movements: Paginated<Move> }>();
const q = ref(props.filters.q);
const type = ref(props.filters.type ?? '');
const warehouse = ref(props.filters.warehouse ? String(props.filters.warehouse) : '');
const run = () => router.get('/inventory/movements', { q: q.value || undefined, type: type.value || undefined, warehouse: warehouse.value || undefined }, { preserveState: true, replace: true });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
</script>

<template>
    <Head title="Stock movements" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Stock movements" description="The stock ledger. Every change to stock is a row here and rows are never edited; a wrong movement is answered by a new one." />
        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <Input v-model="q" class="max-w-xs" placeholder="Search item or document" aria-label="Search movements" />
            <NativeSelect v-model="type" aria-label="Type" class="w-44" :options="[{ value: '', label: 'All types' }, ...types.map((t) => ({ value: t, label: label(t) }))]" />
            <NativeSelect v-model="warehouse" aria-label="Warehouse" class="w-44" :options="[{ value: '', label: 'All warehouses' }, ...warehouses.map((w) => ({ value: String(w.id), label: w.name }))]" />
            <Button type="submit" variant="outline">Filter</Button>
        </form>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[860px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Date</th><th class="p-3 font-medium">Document</th><th class="p-3 font-medium">Type</th><th class="p-3 font-medium">Item</th><th class="p-3 font-medium">Warehouse</th><th class="p-3 text-right font-medium">Quantity</th><th class="p-3 text-right font-medium">Unit cost</th><th class="p-3 text-right font-medium">Value</th><th class="p-3 text-right font-medium">On hand after</th></tr></thead>
                <tbody>
                    <tr v-for="m in movements.data" :key="m.id" class="border-b last:border-0" :data-testid="`move-${m.id}`">
                        <td class="p-3">{{ m.date }}</td><td class="p-3 font-mono">{{ m.reference }}</td>
                        <td class="p-3">{{ label(m.type) }}<span v-if="m.reason" class="block text-xs text-muted-foreground">{{ label(m.reason) }}</span></td>
                        <td class="p-3"><span class="font-medium">{{ m.name }}</span><span class="block font-mono text-xs text-muted-foreground">{{ m.sku }}</span></td>
                        <td class="p-3">{{ m.warehouse }}</td>
                        <td class="p-3 text-right tabular-nums" :class="Number(m.quantity) < 0 ? 'text-red-600' : ''">{{ Number(m.quantity) > 0 ? '+' : '' }}{{ qty(m.quantity) }} {{ m.unit }}</td>
                        <td class="p-3 text-right tabular-nums">{{ formatMoney(Number(m.unit_cost)) }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(m.value)) }}</td>
                        <td class="p-3 text-right tabular-nums">{{ qty(m.balance_quantity) }}</td>
                    </tr>
                    <tr v-if="!movements.data.length"><td colspan="9" class="p-6 text-center text-muted-foreground">No movements yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="movements" />
    </div>
</template>
