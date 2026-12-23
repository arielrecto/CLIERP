<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import ViewToggle from '@/components/foundation/ViewToggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { label } from '@/lib/format';
import type { Paginated } from '@/types';

type Product = {
    id: number; sku: string; name: string; barcode: string | null; type: string;
    can_buy: boolean; can_sell: boolean; is_stocked: boolean; is_consumed: boolean; is_asset: boolean; is_active: boolean;
    base_unit_id: number; purchase_unit_id: number | null; purchase_factor: number; sales_unit_id: number | null; sales_factor: number; list_price: number;
    base_unit: string; purchase_unit: string | null; sales_unit: string | null;
};
type Unit = { id: number; name: string; abbreviation: string };

const props = defineProps<{ filters: { q: string; type: string | null }; products: Paginated<Product>; types: string[]; units: Unit[] }>();
const { can } = usePermissions();
const mode = useViewMode('products');
const search = ref(props.filters.q);
const type = ref(props.filters.type ?? '');
const run = () => router.get('/products', { q: search.value || undefined, type: type.value || undefined }, { preserveState: true, replace: true });

const flags = (p: Product) => [p.can_buy && 'Buy', p.can_sell && 'Sell', p.is_stocked && 'Stock', p.is_consumed && 'Consume', p.is_asset && 'Asset'].filter(Boolean).join(' · ');
const conversion = (p: Product) => [p.purchase_unit && `1 ${p.purchase_unit} = ${p.purchase_factor} ${p.base_unit}`, p.sales_unit && `1 ${p.sales_unit} = ${p.sales_factor} ${p.base_unit}`].filter(Boolean).join('; ');
</script>

<template>
    <Head title="Products" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Products" description="Goods, services and materials. Flags say whether an item is bought, sold, stocked, consumed or an asset. Stock is always kept in the base unit.">
            <ViewToggle v-model="mode" />
            <Button v-if="can('products.products.create')" as-child><Link href="/products/items/create" data-testid="new-product"><Plus /> New product</Link></Button>
        </PageHeader>

        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <input v-model="search" type="search" aria-label="Search products" placeholder="Search name, SKU or barcode…" class="h-9 w-64 rounded-md border bg-card px-3 text-sm">
            <select v-model="type" aria-label="Filter by type" class="h-9 rounded-md border bg-card px-3 text-sm" @change="run">
                <option value="">All types</option><option v-for="t in types" :key="t" :value="t">{{ label(t) }}</option>
            </select>
        </form>

        <p v-if="!products.data.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">No products found.</p>

        <div v-else-if="mode === 'table'" class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">SKU</th><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Type</th><th class="p-3 font-medium">Behaviour</th><th class="p-3 font-medium">Unit</th><th class="p-3 font-medium">Status</th></tr></thead>
                <tbody>
                    <tr v-for="p in products.data" :key="p.id" class="border-b last:border-0" data-testid="product-row">
                        <td class="p-3 font-mono">{{ p.sku }}</td><td class="p-3 font-medium"><Link :href="`/products/items/${p.id}`" class="hover:underline" data-testid="product-link">{{ p.name }}</Link></td><td class="p-3">{{ label(p.type) }}</td>
                        <td class="p-3">{{ flags(p) }}</td><td class="p-3">{{ p.base_unit }}<div v-if="conversion(p)" class="text-xs text-muted-foreground">{{ conversion(p) }}</div></td>
                        <td class="p-3"><StatusPill :status="p.is_active ? 'active' : 'inactive'" /></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="p in products.data" :key="p.id" class="grid gap-2 min-w-0 rounded-2xl border bg-card p-5" data-testid="product-row">
                <div class="flex items-start justify-between gap-2"><div><h2 class="font-semibold"><Link :href="`/products/items/${p.id}`" class="hover:underline" data-testid="product-link">{{ p.name }}</Link></h2><p class="font-mono text-xs text-muted-foreground">{{ p.sku }}</p></div><StatusPill :status="p.is_active ? 'active' : 'inactive'" /></div>
                <p class="text-sm">{{ label(p.type) }} · {{ flags(p) }}</p>
                <p class="text-sm text-muted-foreground">Base unit {{ p.base_unit }}<template v-if="conversion(p)"> · {{ conversion(p) }}</template></p>
            </article>
        </div>

        <Pagination :page="products" />

    </div>
</template>
