<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Barcode, Package, Tag } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney, label } from '@/lib/format';

type Unit = { id: number; name: string; abbreviation: string };
const props = defineProps<{ product: Record<string, any> | null; types: string[]; units: Unit[] }>();
const { can } = usePermissions();
// No product yet means the blank sheet: Save creates it.
const isNew = computed(() => props.product === null);
const BLANK = {
    id: 0, sku: '', name: '', barcode: null, type: 'goods', can_buy: true, can_sell: true, is_stocked: true, is_consumed: false, is_asset: false, is_active: true,
    base_unit_id: props.units[0]?.id ?? '', purchase_unit_id: null, purchase_factor: 1, sales_unit_id: null, sales_factor: 1, list_price: 0, image: null, sales_unit: null, base_unit: null,
};
const p = computed<Record<string, any>>(() => props.product ?? BLANK);
const canEdit = computed(() => can(isNew.value ? 'products.products.create' : 'products.products.configure'));
const tabs = [{ key: 'general', label: 'General' }, { key: 'units', label: 'Units & price' }];
const tab = ref('general');

const fields = () => ({
    sku: p.value.sku, name: p.value.name, barcode: p.value.barcode ?? '', type: p.value.type,
    can_buy: p.value.can_buy as boolean, can_sell: p.value.can_sell as boolean, is_stocked: p.value.is_stocked as boolean, is_consumed: p.value.is_consumed as boolean, is_asset: p.value.is_asset as boolean, is_active: p.value.is_active as boolean,
    base_unit_id: String(p.value.base_unit_id), purchase_unit_id: p.value.purchase_unit_id ? String(p.value.purchase_unit_id) : '', purchase_factor: String(p.value.purchase_factor),
    sales_unit_id: p.value.sales_unit_id ? String(p.value.sales_unit_id) : '', sales_factor: String(p.value.sales_factor), list_price: String(p.value.list_price),
});
const form = useRecordForm(() => p.value.id, fields);
form.transform((d) => ({ ...d, barcode: d.barcode || null, purchase_unit_id: d.purchase_unit_id || null, sales_unit_id: d.sales_unit_id || null }));
const save = () => (isNew.value ? form.post('/products') : form.put(`/products/items/${p.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() }));
const discard = () => { if (isNew.value) { router.visit('/products'); return; } form.reset(); form.clearErrors(); };
const unitOptions = (none?: string) => [...(none ? [{ value: '', label: none }] : []), ...props.units.map((u) => ({ value: String(u.id), label: `${u.name} (${u.abbreviation})` }))];
const base = computed(() => props.units.find((u) => String(u.id) === form.base_unit_id)?.abbreviation ?? '');
const differs = (id: string) => id !== '' && id !== form.base_unit_id;
const flags = computed(() => [p.value.can_buy && 'Buy', p.value.can_sell && 'Sell', p.value.is_stocked && 'Stock', p.value.is_consumed && 'Consume', p.value.is_asset && 'Asset'].filter(Boolean).join(' · '));
</script>

<template>
    <Head :title="isNew ? 'New product' : p.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'product', id: p.id }" v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :initials="p.name.slice(0, 2).toUpperCase() || '+'" :image="p.image ?? null" :file-owner="isNew ? null : { type: 'product', id: p.id }" :creating="isNew" title-placeholder="Product name" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/products" class="underline">Products</Link> / {{ isNew ? 'New product' : p.name }}</p></template>
            <template #lines>
                <RecordLine :icon="Package">{{ p.sku }} · {{ label(p.type) }}</RecordLine>
                <RecordLine v-if="p.barcode" :icon="Barcode">{{ p.barcode }}</RecordLine>
                <RecordLine :icon="Tag">{{ flags || 'No flags' }} · {{ formatMoney(p.list_price) }} per {{ p.sales_unit ?? p.base_unit }}</RecordLine>
            </template>
            <template #status><StatusPill v-if="!isNew" :status="p.is_active ? 'active' : 'inactive'" /></template>

            <template v-if="tab === 'general'">
                <RecordSection title="Product">
                    <RecordField v-model="form.sku" label="SKU" :readonly="!canEdit" :error="form.errors.sku" testid="f-sku" />
                    <RecordField v-model="form.type" label="Type" type="select" :options="types.map((t) => ({ value: t, label: label(t) }))" :readonly="!canEdit" :error="form.errors.type" />
                    <RecordField v-model="form.barcode" label="Barcode" :readonly="!canEdit" :error="form.errors.barcode" />
                    <RecordField v-model="form.is_active" label="Active" type="checkbox" :readonly="!canEdit" />
                </RecordSection>
                <RecordSection title="What it is used for">
                    <RecordField v-model="form.can_buy" label="Can be bought" type="checkbox" :readonly="!canEdit" :error="form.errors.can_buy" />
                    <RecordField v-model="form.can_sell" label="Can be sold" type="checkbox" :readonly="!canEdit" />
                    <RecordField v-model="form.is_stocked" label="Kept in stock" type="checkbox" :readonly="!canEdit" :error="form.errors.is_stocked" />
                    <RecordField v-model="form.is_consumed" label="Consumed internally" type="checkbox" :readonly="!canEdit" />
                    <RecordField v-model="form.is_asset" label="Fixed asset" type="checkbox" :readonly="!canEdit" />
                </RecordSection>
            </template>

            <template v-else>
                <RecordSection title="Units">
                    <RecordField v-model="form.base_unit_id" label="Base unit" type="select" :options="unitOptions()" :readonly="!canEdit" :error="form.errors.base_unit_id" hint="Stock is always kept in the base unit." />
                    <RecordField v-model="form.purchase_unit_id" label="Purchase unit" type="select" :options="unitOptions('Same as base')" :readonly="!canEdit" :error="form.errors.purchase_unit_id" />
                    <RecordField v-if="differs(form.purchase_unit_id)" v-model="form.purchase_factor" :label="`1 purchase unit = ? ${base}`" type="number" step="any" :readonly="!canEdit" :error="form.errors.purchase_factor" />
                    <RecordField v-model="form.sales_unit_id" label="Sales unit" type="select" :options="unitOptions('Same as base')" :readonly="!canEdit" :error="form.errors.sales_unit_id" />
                    <RecordField v-if="differs(form.sales_unit_id)" v-model="form.sales_factor" :label="`1 sales unit = ? ${base}`" type="number" step="any" :readonly="!canEdit" :error="form.errors.sales_factor" />
                </RecordSection>
                <RecordSection title="Price">
                    <RecordField v-model="form.list_price" label="List price (₱)" type="number" step="0.01" :readonly="!canEdit" :error="form.errors.list_price" testid="f-price" />
                </RecordSection>
            </template>
        </RecordSheet>
    </div>
</template>
