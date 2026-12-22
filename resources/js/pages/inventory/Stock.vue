<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowLeftRight, Boxes, PackagePlus, SlidersHorizontal, Warehouse } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Balance = { id: number; sku: string; name: string; unit: string | null; warehouse: string; warehouse_code: string; quantity: string; value: string; average_cost: string; reserved: string; incoming: string };
const props = defineProps<{
    filters: { q: string; warehouse: number | null }; balances: Paginated<Balance>; totalValue: string;
    products: { id: number; sku: string; name: string }[]; warehouses: { id: number; code: string; name: string; is_default: boolean }[]; reasons: string[]; today: string;
}>();
const { can } = usePermissions();
const q = ref(props.filters.q);
const wh = ref(props.filters.warehouse ? String(props.filters.warehouse) : '');
const run = () => router.get('/inventory/stock', { q: q.value || undefined, warehouse: wh.value || undefined }, { preserveState: true, replace: true });
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });

const mode = ref<'opening' | 'adjust' | 'transfer' | null>(null);
const defaultWh = () => String(props.warehouses.find((w) => w.is_default)?.id ?? props.warehouses[0]?.id ?? '');
const form = useForm({ product_id: '', warehouse_id: '', from_id: '', to_id: '', date: props.today, quantity: '', unit_cost: '', reason: 'count_variance', note: '' });
function openAction(m: 'opening' | 'adjust' | 'transfer') {
    form.reset();
    form.clearErrors();
    form.date = props.today;
    form.warehouse_id = defaultWh();
    form.from_id = defaultWh();
    form.to_id = String(props.warehouses.find((w) => String(w.id) !== form.from_id)?.id ?? '');
    mode.value = m;
}
function submit() {
    if (!mode.value) return;
    form.transform((d) => (mode.value === 'transfer'
        ? { product_id: d.product_id, from_id: d.from_id, to_id: d.to_id, quantity: d.quantity, date: d.date, note: d.note || null }
        : { ...d, unit_cost: d.unit_cost === '' ? null : d.unit_cost, note: d.note || null })).post(`/inventory/stock/${mode.value}`, { preserveScroll: true, onSuccess: () => (mode.value = null) });
}
const productOptions = () => [{ value: '', label: 'Choose an item…' }, ...props.products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))];
const whOptions = () => props.warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }));
const titles = { opening: 'Opening stock', adjust: 'Adjust stock', transfer: 'Transfer stock' };
</script>

<template>
    <Head title="Stock" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Stock" description="What is on hand in each warehouse, valued at weighted-average cost. Receipts and issues come from Purchasing and Sales; here you enter opening stock, adjustments and transfers.">
            <Button v-if="can('inventory.stock.opening')" variant="outline" data-testid="opening-stock" @click="openAction('opening')"><PackagePlus /> Opening stock</Button>
            <Button v-if="can('inventory.stock.adjust')" variant="outline" data-testid="adjust-stock" @click="openAction('adjust')"><SlidersHorizontal /> Adjust</Button>
            <Button v-if="can('inventory.stock.transfer')" data-testid="transfer-stock" @click="openAction('transfer')"><ArrowLeftRight /> Transfer</Button>
        </PageHeader>

        <KpiRow>
            <KpiCard testid="total-value" :value="formatMoney(Number(totalValue))" label="Total stock value" note="Weighted-average cost" :icon="Boxes" tone="pink" />
            <KpiCard :value="String(balances.total)" label="Item and warehouse lines" :icon="Warehouse" />
        </KpiRow>

        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <Input v-model="q" class="max-w-xs" placeholder="Search item" aria-label="Search stock" />
            <NativeSelect v-model="wh" aria-label="Warehouse" class="w-48" :options="[{ value: '', label: 'All warehouses' }, ...whOptions()]" />
            <Button type="submit" variant="outline">Filter</Button>
        </form>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[960px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Item</th><th class="p-3 font-medium">Warehouse</th><th class="p-3 text-right font-medium">On hand</th><th class="p-3 text-right font-medium">Reserved</th><th class="p-3 text-right font-medium">Available</th><th class="p-3 text-right font-medium">Incoming</th><th class="p-3 text-right font-medium">Average cost</th><th class="p-3 text-right font-medium">Value</th></tr></thead>
                <tbody>
                    <tr v-for="b in balances.data" :key="b.id" class="border-b last:border-0" :data-testid="`stock-${b.sku}-${b.warehouse_code}`">
                        <td class="p-3"><span class="font-medium">{{ b.name }}</span><span class="block font-mono text-xs text-muted-foreground">{{ b.sku }}</span></td>
                        <td class="p-3">{{ b.warehouse }}</td>
                        <td class="p-3 text-right tabular-nums">{{ qty(b.quantity) }} {{ b.unit }}</td><td class="p-3 text-right tabular-nums" :class="Number(b.reserved) > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-muted-foreground'" :data-testid="`reserved-${b.sku}`">{{ qty(b.reserved) }}</td><td class="p-3 text-right font-medium tabular-nums" :data-testid="`available-${b.sku}`">{{ qty(String(Number(b.quantity) - Number(b.reserved))) }}</td><td class="p-3 text-right tabular-nums" :class="Number(b.incoming) > 0 ? 'text-primary' : 'text-muted-foreground'">{{ qty(b.incoming) }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(b.average_cost)) }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(b.value)) }}</td>
                    </tr>
                    <tr v-if="!balances.data.length"><td colspan="8" class="p-6 text-center text-muted-foreground">No stock on hand. Enter opening stock to begin.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="balances" />

        <Dialog :open="!!mode" @update:open="(v) => !v && (mode = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ mode ? titles[mode] : '' }}</DialogTitle>
                    <DialogDescription v-if="mode === 'opening'">Starting quantity and unit cost, in the item's base unit.</DialogDescription>
                    <DialogDescription v-else-if="mode === 'adjust'">Use a positive quantity to add and a negative one to remove. Removals are valued at average cost.</DialogDescription>
                    <DialogDescription v-else>Moves stock at cost between two warehouses.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Item" for="s-product" :error="form.errors.product_id" class="sm:col-span-2"><NativeSelect id="s-product" v-model="form.product_id" :options="productOptions()" /></FormField>
                    <template v-if="mode === 'transfer'">
                        <FormField label="From" for="s-from" :error="form.errors.from_id"><NativeSelect id="s-from" v-model="form.from_id" :options="whOptions()" /></FormField>
                        <FormField label="To" for="s-to" :error="form.errors.to_id"><NativeSelect id="s-to" v-model="form.to_id" :options="whOptions()" /></FormField>
                    </template>
                    <FormField v-else label="Warehouse" for="s-wh" :error="form.errors.warehouse_id"><NativeSelect id="s-wh" v-model="form.warehouse_id" :options="whOptions()" /></FormField>
                    <FormField label="Date" for="s-date" :error="form.errors.date"><Input id="s-date" v-model="form.date" type="date" required /></FormField>
                    <FormField label="Quantity" for="s-qty" :error="form.errors.quantity"><Input id="s-qty" v-model="form.quantity" type="number" step="0.0001" required /></FormField>
                    <FormField v-if="mode === 'opening'" label="Unit cost (₱)" for="s-cost" :error="form.errors.unit_cost"><Input id="s-cost" v-model="form.unit_cost" type="number" min="0" step="0.0001" required /></FormField>
                    <template v-if="mode === 'adjust'">
                        <FormField label="Reason" for="s-reason" :error="form.errors.reason"><NativeSelect id="s-reason" v-model="form.reason" :options="reasons.map((r) => ({ value: r, label: label(r) }))" /></FormField>
                        <FormField label="Unit cost (only to add to an empty item)" for="s-acost" :error="form.errors.unit_cost" class="sm:col-span-2"><Input id="s-acost" v-model="form.unit_cost" type="number" min="0" step="0.0001" /></FormField>
                    </template>
                    <FormField v-if="mode !== 'opening'" label="Note" for="s-note" class="sm:col-span-2"><Input id="s-note" v-model="form.note" /></FormField>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="mode = null">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-stock">Record</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
