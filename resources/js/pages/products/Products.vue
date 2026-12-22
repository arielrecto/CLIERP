<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import ViewToggle from '@/components/foundation/ViewToggle.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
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

const { open, editing, form, openForm, submit } = useFormDialog<Product, Record<string, any>>(
    { create: '/products', update: (p) => `/products/items/${p.id}` },
    (p) => ({
        sku: p?.sku ?? '', name: p?.name ?? '', barcode: p?.barcode ?? '', type: p?.type ?? 'goods',
        can_buy: p?.can_buy ?? true, can_sell: p?.can_sell ?? true, is_stocked: p?.is_stocked ?? true, is_consumed: p?.is_consumed ?? false, is_asset: p?.is_asset ?? false,
        base_unit_id: p?.base_unit_id ?? props.units[0]?.id ?? '', purchase_unit_id: p?.purchase_unit_id ?? '', purchase_factor: p?.purchase_factor ?? 1,
        sales_unit_id: p?.sales_unit_id ?? '', sales_factor: p?.sales_factor ?? 1, list_price: p?.list_price ?? 0, is_active: p?.is_active ?? true,
    }),
);

const unitOptions = (none: string) => [{ value: '', label: none }, ...props.units.map((u) => ({ value: u.id, label: `${u.name} (${u.abbreviation})` }))];
const baseAbbr = () => props.units.find((u) => u.id === Number(form.base_unit_id))?.abbreviation ?? '';
const differs = (id: unknown) => id !== '' && id !== null && Number(id) !== Number(form.base_unit_id);
const flags = (p: Product) => [p.can_buy && 'Buy', p.can_sell && 'Sell', p.is_stocked && 'Stock', p.is_consumed && 'Consume', p.is_asset && 'Asset'].filter(Boolean).join(' · ');
const conversion = (p: Product) => [p.purchase_unit && `1 ${p.purchase_unit} = ${p.purchase_factor} ${p.base_unit}`, p.sales_unit && `1 ${p.sales_unit} = ${p.sales_factor} ${p.base_unit}`].filter(Boolean).join('; ');
</script>

<template>
    <Head title="Products" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Products" description="Goods, services and materials. Flags say whether an item is bought, sold, stocked, consumed or an asset. Stock is always kept in the base unit.">
            <ViewToggle v-model="mode" />
            <Button v-if="can('products.products.create')" data-testid="new-product" @click="openForm(null)"><Plus /> New product</Button>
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
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">SKU</th><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Type</th><th class="p-3 font-medium">Behaviour</th><th class="p-3 font-medium">Unit</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="p in products.data" :key="p.id" class="border-b last:border-0" data-testid="product-row">
                        <td class="p-3 font-mono">{{ p.sku }}</td><td class="p-3 font-medium">{{ p.name }}</td><td class="p-3">{{ label(p.type) }}</td>
                        <td class="p-3">{{ flags(p) }}</td><td class="p-3">{{ p.base_unit }}<div v-if="conversion(p)" class="text-xs text-muted-foreground">{{ conversion(p) }}</div></td>
                        <td class="p-3"><StatusPill :status="p.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('products.products.configure')" variant="outline" size="sm" @click="openForm(p)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="p in products.data" :key="p.id" class="grid gap-2 rounded-2xl border bg-card p-5" data-testid="product-row">
                <div class="flex items-start justify-between gap-2"><div><h2 class="font-semibold">{{ p.name }}</h2><p class="font-mono text-xs text-muted-foreground">{{ p.sku }}</p></div><StatusPill :status="p.is_active ? 'active' : 'inactive'" /></div>
                <p class="text-sm">{{ label(p.type) }} · {{ flags(p) }}</p>
                <p class="text-sm text-muted-foreground">Base unit {{ p.base_unit }}<template v-if="conversion(p)"> · {{ conversion(p) }}</template></p>
                <div v-if="can('products.products.configure')"><Button variant="outline" size="sm" @click="openForm(p)">Edit</Button></div>
            </article>
        </div>

        <Pagination :page="products" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit product' : 'New product' }}</DialogTitle>
                    <DialogDescription>Buying and selling units convert to the base unit with the factor you enter.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="SKU" for="p-sku" :error="form.errors.sku"><Input id="p-sku" v-model="form.sku" required /></FormField>
                    <FormField label="Type" for="p-type" :error="form.errors.type"><NativeSelect id="p-type" v-model="form.type" :options="types.map((v) => ({ value: v, label: label(v) }))" /></FormField>
                    <FormField label="Name" for="p-name" :error="form.errors.name" class="sm:col-span-2"><Input id="p-name" v-model="form.name" required /></FormField>
                    <FormField label="Barcode" for="p-bar" :error="form.errors.barcode"><Input id="p-bar" v-model="form.barcode" /></FormField>
                    <FormField label="Base unit" for="p-base" :error="form.errors.base_unit_id"><NativeSelect id="p-base" v-model="form.base_unit_id" :options="units.map((u) => ({ value: u.id, label: `${u.name} (${u.abbreviation})` }))" /></FormField>

                    <fieldset class="flex flex-wrap gap-4 sm:col-span-2"><legend class="mb-1 text-sm font-medium">Behaviour</legend>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.can_buy" type="checkbox" class="size-4 accent-primary"> Can be bought</label>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.can_sell" type="checkbox" class="size-4 accent-primary"> Can be sold</label>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_stocked" type="checkbox" class="size-4 accent-primary" data-testid="flag-stocked"> Kept in stock</label>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_consumed" type="checkbox" class="size-4 accent-primary"> Consumed</label>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_asset" type="checkbox" class="size-4 accent-primary"> Fixed asset</label>
                    </fieldset>
                    <p v-if="form.errors.is_stocked || form.errors.can_buy" class="text-sm text-red-600 sm:col-span-2">{{ form.errors.is_stocked || form.errors.can_buy }}</p>

                    <FormField label="Purchase unit" for="p-pu" :error="form.errors.purchase_unit_id"><NativeSelect id="p-pu" v-model="form.purchase_unit_id" :options="unitOptions('Same as base')" /></FormField>
                    <FormField v-if="differs(form.purchase_unit_id)" :label="`1 purchase unit = ? ${baseAbbr()}`" for="p-pf" :error="form.errors.purchase_factor"><Input id="p-pf" v-model="form.purchase_factor" type="number" min="0.0001" step="0.0001" /></FormField><div v-else />
                    <FormField label="Sales unit" for="p-su" :error="form.errors.sales_unit_id"><NativeSelect id="p-su" v-model="form.sales_unit_id" :options="unitOptions('Same as base')" /></FormField>
                    <FormField v-if="differs(form.sales_unit_id)" :label="`1 sales unit = ? ${baseAbbr()}`" for="p-sf" :error="form.errors.sales_factor"><Input id="p-sf" v-model="form.sales_factor" type="number" min="0.0001" step="0.0001" /></FormField><div v-else />

                    <FormField label="List price per sales unit (VAT-exclusive)" for="p-price" :error="form.errors.list_price" class="sm:col-span-2"><Input id="p-price" v-model="form.list_price" type="number" min="0" step="0.01" /></FormField>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-product">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
