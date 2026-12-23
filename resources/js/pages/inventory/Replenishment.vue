<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ListChecks, Plus, ShoppingCart } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';

type Row = { id: number; product_id: number; sku: string; name: string; unit: string | null; warehouse_id: number; warehouse: string; on_hand: string; min: string; max: string; daily_use: string; cover_days: number | null; status: string; suggested: string };
const props = defineProps<{
    filters: { warehouse: number | null }; rows: Row[]; kpis: { order_now: number; watch: number; tracked: number }; windowDays: number;
    warehouses: { id: number; code: string; name: string }[]; products: { id: number; sku: string; name: string }[]; canSource: boolean;
}>();
const { can } = usePermissions();
const n = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const tab = ref<'order_now' | 'all'>('order_now');
const shown = computed(() => (tab.value === 'all' ? props.rows : props.rows.filter((r) => r.status === 'order_now')));
const wh = ref(props.filters.warehouse ? String(props.filters.warehouse) : '');
const filter = () => router.get('/inventory/replenishment', { warehouse: wh.value || undefined }, { preserveState: true, replace: true });

// The shopping list is handed to Purchasing by link, so Inventory never depends on that module.
const picked = reactive(new Set<number>());
const toggle = (r: Row) => (picked.has(r.id) ? picked.delete(r.id) : picked.add(r.id));
const sourcingUrl = computed(() => `/purchasing/rfqs/create?items=${props.rows.filter((r) => picked.has(r.id) && Number(r.suggested) > 0).map((r) => `${r.product_id}:${Number(r.suggested)}`).join(',')}`);

const open = ref(false);
const form = useForm({ product_id: '', warehouse_id: '', min_level: '', max_level: '' });
function openForm(r?: Row) {
    form.reset(); form.clearErrors();
    form.product_id = r ? String(r.product_id) : ''; form.warehouse_id = String(r?.warehouse_id ?? props.warehouses[0]?.id ?? '');
    form.min_level = r?.min ?? ''; form.max_level = r?.max ?? '';
    open.value = true;
}
const save = () => form.post('/inventory/replenishment', { preserveScroll: true, onSuccess: () => (open.value = false) });
const remove = (r: Row) => router.delete(`/inventory/replenishment/${r.id}`, { preserveScroll: true });
</script>

<template>
    <Head title="Replenishment" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Replenishment" description="Set a reorder point and a refill-to level per item and warehouse. When stock falls to the reorder point it shows here, with how many days it will last at the recent pace of sales.">
            <Button v-if="can('inventory.levels.configure')" data-testid="set-levels" @click="openForm()"><Plus /> Set levels</Button>
        </PageHeader>
        <KpiRow>
            <KpiCard :value="String(kpis.order_now)" label="Need to order now" note="At or below the reorder point" :warn="kpis.order_now > 0" :icon="AlertTriangle" tone="pink" />
            <KpiCard :value="String(kpis.watch)" label="Running low" note="Within 30% of the reorder point" :icon="ListChecks" />
            <KpiCard :value="String(kpis.tracked)" label="Items with levels set" :icon="ShoppingCart" tone="pink" />
        </KpiRow>

        <SectionCard title="Reorder levels" :subtitle="`Days of cover use the last ${windowDays} days of issues`">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <div class="flex gap-1.5"><button v-for="t in [['order_now', 'Need to order'], ['all', 'All items']]" :key="t[0]" type="button" class="min-h-9 rounded-full border px-3.5 text-sm" :class="tab === t[0] ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent'" @click="tab = t[0] as 'order_now' | 'all'">{{ t[1] }}</button></div>
                <NativeSelect v-model="wh" aria-label="Warehouse" class="w-48" :options="[{ value: '', label: 'All warehouses' }, ...warehouses.map((w) => ({ value: String(w.id), label: w.code }))]" /><Button variant="outline" @click="filter">Filter</Button>
                <Button v-if="canSource && can('purchasing.rfqs.manage')" as-child class="ml-auto" :disabled="!picked.size"><Link :href="sourcingUrl" data-testid="make-rfq"><ShoppingCart /> Create RFQ for {{ picked.size }} selected</Link></Button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th v-if="canSource" class="w-8 p-2" /><th class="p-2 font-medium">Item</th><th class="p-2 font-medium">Warehouse</th><th class="p-2 text-right font-medium">On hand</th><th class="p-2 text-right font-medium">Reorder at</th><th class="p-2 text-right font-medium">Refill to</th><th class="p-2 text-right font-medium">Days of cover</th><th class="p-2 text-right font-medium">Suggested</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                    <tbody>
                        <tr v-for="r in shown" :key="r.id" class="border-b last:border-0" :data-testid="`level-${r.sku}-${r.warehouse}`">
                            <td v-if="canSource" class="p-2"><input type="checkbox" :disabled="Number(r.suggested) <= 0" :checked="picked.has(r.id)" :aria-label="`Select ${r.name}`" @change="toggle(r)"></td>
                            <td class="p-2"><b>{{ r.name }}</b><span class="block font-mono text-xs text-muted-foreground">{{ r.sku }}</span></td><td class="p-2">{{ r.warehouse }}</td>
                            <td class="p-2 text-right tabular-nums">{{ n(r.on_hand) }} {{ r.unit }}</td><td class="p-2 text-right tabular-nums">{{ n(r.min) }}</td><td class="p-2 text-right tabular-nums">{{ n(r.max) }}</td>
                            <td class="p-2 text-right tabular-nums">{{ r.cover_days ?? '—' }}</td><td class="p-2 text-right tabular-nums" :data-testid="`suggest-${r.sku}`">{{ Number(r.suggested) > 0 ? n(r.suggested) : '—' }}</td>
                            <td class="p-2"><StatusPill :status="r.status === 'order_now' ? 'on_hold' : r.status === 'watch' ? 'pending' : 'active'" /><span class="ml-1 text-xs text-muted-foreground">{{ r.status === 'order_now' ? 'Order now' : r.status === 'watch' ? 'Watch' : 'Healthy' }}</span></td>
                            <td class="p-2"><div v-if="can('inventory.levels.configure')" class="flex justify-end gap-1"><Button size="sm" variant="ghost" @click="openForm(r)">Edit</Button><Button size="sm" variant="ghost" @click="remove(r)">Remove</Button></div></td>
                        </tr>
                        <tr v-if="!shown.length"><td :colspan="canSource ? 10 : 9" class="p-6 text-center text-muted-foreground">{{ tab === 'all' ? 'No levels set yet. Use Set levels to begin.' : 'Nothing is at its reorder point.' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-muted-foreground">Suggested quantity fills back up to the refill-to level, rounded up to a whole unit. It does not count orders already placed, so check Purchasing before ordering.</p>
        </SectionCard>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reorder levels</DialogTitle><DialogDescription>In the item's base unit. Saving again for the same item and warehouse updates it.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Item" for="l-item" :error="form.errors.product_id"><NativeSelect id="l-item" v-model="form.product_id" :options="[{ value: '', label: 'Choose…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" /></FormField>
                    <FormField label="Warehouse" for="l-wh" :error="form.errors.warehouse_id"><NativeSelect id="l-wh" v-model="form.warehouse_id" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    <div class="grid grid-cols-2 gap-4">
                        <FormField label="Reorder at" for="l-min" :error="form.errors.min_level"><Input id="l-min" v-model="form.min_level" type="number" min="0" step="0.0001" required /></FormField>
                        <FormField label="Refill to" for="l-max" :error="form.errors.max_level"><Input id="l-max" v-model="form.max_level" type="number" min="0" step="0.0001" required /></FormField>
                    </div>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-level">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
