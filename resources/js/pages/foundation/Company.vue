<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Clock, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { label } from '@/lib/format';
import type { CompanyRow } from '@/types';

const props = defineProps<{ company: CompanyRow | null; taxClasses: string[]; costingMethods: string[] }>();
const { can } = usePermissions();
const isNew = computed(() => props.company === null);
const BLANK: CompanyRow = {
    id: 0, name: '', legal_name: null, tin: null, tax_class: 'vat', currency: 'PHP', timezone: 'Asia/Manila', status: 'active', costing: 'weighted_average',
    invoice_prefix: 'SI', coa_version: null, is_current: false,
};
const c = computed(() => props.company ?? BLANK);
const canEdit = computed(() => can(isNew.value ? 'foundation.companies.create' : 'foundation.companies.configure'));
const tabs = computed(() => (isNew.value ? [] : [{ key: 'general', label: 'General' }]));
const tab = ref('general');
const opts = (values: string[]) => values.map((v) => ({ value: v, label: label(v) }));

const fields = () => ({
    name: c.value.name, legal_name: c.value.legal_name ?? '', tin: c.value.tin ?? '', tax_class: c.value.tax_class, currency: c.value.currency, timezone: c.value.timezone,
    status: c.value.status, costing: c.value.costing, invoice_prefix: c.value.invoice_prefix, coa_version: c.value.coa_version ?? '',
});
const form = useRecordForm(() => c.value.id, fields);
const save = () => isNew.value
    ? form.post('/foundation/companies')
    : form.put(`/foundation/companies/${c.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/foundation/companies'); return; } form.reset(); form.clearErrors(); };
</script>

<template>
    <Head :title="isNew ? 'New company' : c.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'company', id: c.id }"
            v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :creating="isNew" title-placeholder="Company name" tone="sage" :tabs="tabs"
            :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard"
        >
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/foundation/companies" class="underline">Company</Link> / {{ isNew ? 'New' : c.name }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="Building2">{{ c.legal_name || 'No legal name yet' }}</RecordLine>
                <RecordLine :icon="Receipt">{{ label(c.tax_class) }} · {{ c.currency }}<template v-if="c.tin"> · TIN {{ c.tin }}</template></RecordLine>
                <RecordLine :icon="Clock">{{ c.timezone }}</RecordLine>
            </template>
            <template v-if="!isNew" #status>
                <StatusPill :status="c.status" />
                <span v-if="c.is_current" class="text-xs font-medium text-primary">Working in this company</span>
            </template>

            <p v-if="isNew" class="text-sm text-muted-foreground">Default roles and this year's twelve fiscal periods are created for a new company.</p>
            <RecordSection title="Legal">
                <RecordField v-model="form.legal_name" label="Legal name" :readonly="!canEdit" :error="form.errors.legal_name" />
                <RecordField v-model="form.tin" label="TIN" placeholder="000-000-000-000" :readonly="!canEdit" :error="form.errors.tin" />
                <RecordField v-model="form.tax_class" label="Tax class" type="select" :options="opts(taxClasses)" :readonly="!canEdit" :error="form.errors.tax_class" />
                <RecordField v-model="form.status" label="Status" type="select" :options="opts(['active', 'inactive'])" :readonly="!canEdit" :error="form.errors.status" />
            </RecordSection>
            <RecordSection title="Settings">
                <RecordField v-model="form.currency" label="Currency" :readonly="!canEdit" :error="form.errors.currency" />
                <RecordField v-model="form.timezone" label="Time zone" :readonly="!canEdit" :error="form.errors.timezone" />
                <RecordField v-model="form.costing" label="Inventory costing" type="select" :options="opts(costingMethods)" :readonly="!canEdit" :error="form.errors.costing" />
                <RecordField v-model="form.invoice_prefix" label="Invoice prefix" :readonly="!canEdit" :error="form.errors.invoice_prefix" />
                <RecordField v-model="form.coa_version" label="Chart of accounts version" :readonly="!canEdit" :error="form.errors.coa_version" />
            </RecordSection>
        </RecordSheet>
    </div>
</template>
