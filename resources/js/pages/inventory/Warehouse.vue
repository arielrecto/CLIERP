<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { MapPin, Package, Warehouse as WarehouseIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type Warehouse = { id: number; code: string; name: string; address: string | null; is_default: boolean; is_active: boolean; items: number; value: string };
const props = defineProps<{ warehouse: Warehouse | null }>();
const { can } = usePermissions();
// No warehouse yet means the blank sheet: Save creates it.
const isNew = computed(() => props.warehouse === null);
const BLANK: Warehouse = { id: 0, code: '', name: '', address: null, is_default: false, is_active: true, items: 0, value: '0' };
const w = computed(() => props.warehouse ?? BLANK);
const canEdit = computed(() => can('inventory.warehouses.configure'));
const tabs = [{ key: 'general', label: 'General' }];
const tab = ref('general');

const fields = () => ({ code: w.value.code, name: w.value.name, address: w.value.address ?? '', is_default: w.value.is_default, is_active: w.value.is_active });
const form = useRecordForm(() => w.value.id, fields);
form.transform((d) => ({ ...d, address: d.address || null }));
const save = () => (isNew.value ? form.post('/inventory/warehouses') : form.put(`/inventory/warehouses/${w.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() }));
const discard = () => { if (isNew.value) { router.visit('/inventory/warehouses'); return; } form.reset(); form.clearErrors(); };
</script>

<template>
    <Head :title="isNew ? 'New warehouse' : w.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'warehouse', id: w.id }" v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :initials="w.code.slice(0, 2) || '+'" :creating="isNew" title-placeholder="Warehouse name" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/inventory/warehouses" class="underline">Warehouses</Link> / {{ isNew ? 'New warehouse' : w.name }}</p></template>
            <template #lines>
                <RecordLine :icon="WarehouseIcon">{{ w.code }}<template v-if="w.is_default"> · Default warehouse</template></RecordLine>
                <RecordLine v-if="w.address" :icon="MapPin">{{ w.address }}</RecordLine>
                <RecordLine :icon="Package">{{ w.items }} items · {{ formatMoney(Number(w.value)) }} at cost</RecordLine>
            </template>
            <template #status><StatusPill v-if="!isNew" :status="w.is_active ? 'active' : 'inactive'" /></template>

            <RecordSection title="Warehouse">
                <RecordField v-if="isNew" v-model="form.code" label="Code" placeholder="MAIN" :error="form.errors.code" hint="Fixed once saved, because the stock ledger refers to it." />
                <RecordField v-else :model-value="w.code" label="Code" readonly hint="Fixed because the stock ledger refers to it." />
                <RecordField v-model="form.address" label="Address" type="textarea" :readonly="!canEdit" :error="form.errors.address" />
                <RecordField v-model="form.is_default" label="Default warehouse" type="checkbox" :readonly="!canEdit" :error="form.errors.is_default" />
                <RecordField v-model="form.is_active" label="Active" type="checkbox" :readonly="!canEdit" :error="form.errors.is_active" hint="A warehouse that holds stock, or the default one, cannot be deactivated." />
            </RecordSection>
            <RecordSection v-if="!isNew" title="Stock">
                <RecordField :model-value="String(w.items)" label="Items on hand" readonly />
                <RecordField :model-value="formatMoney(Number(w.value))" label="Stock value" readonly />
                <p class="mt-2 text-sm"><Link href="/inventory/locations" class="underline">Bin locations</Link> · <Link href="/inventory/stock" class="underline">Stock on hand</Link></p>
            </RecordSection>
        </RecordSheet>
    </div>
</template>
