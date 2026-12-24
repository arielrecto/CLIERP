<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Briefcase, MapPin, User } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type Person = { id: number; name: string; territory: string | null; target: string; plan_id: number | null; plan: string | null; is_active: boolean; employee_id: number | null };
const props = defineProps<{ person: Person | null; plans: { id: number; name: string }[]; employees: { id: number; code: string; name: string }[] }>();
const { can } = usePermissions();
// No salesperson yet means the blank sheet: Save adds them.
const isNew = computed(() => props.person === null);
const BLANK: Person = { id: 0, name: '', territory: null, target: '0', plan_id: null, plan: null, is_active: true, employee_id: null };
const s = computed(() => props.person ?? BLANK);
const canEdit = computed(() => can('sales.salespeople.manage'));
const tabs = [{ key: 'general', label: 'General' }];
const tab = ref('general');

const fields = () => ({ name: s.value.name, employee_id: s.value.employee_id ? String(s.value.employee_id) : '', territory: s.value.territory ?? '', monthly_target: String(Number(s.value.target)), commission_plan_id: s.value.plan_id ? String(s.value.plan_id) : '', is_active: s.value.is_active });
const form = useRecordForm(() => s.value.id, fields);
form.transform((d) => ({ ...d, employee_id: d.employee_id || null, territory: d.territory || null, monthly_target: d.monthly_target || null, commission_plan_id: d.commission_plan_id || null }));
const save = () => (isNew.value ? form.post('/sales/salespeople') : form.put(`/sales/salespeople/${s.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() }));
const discard = () => { if (isNew.value) { router.visit('/sales/salespeople'); return; } form.reset(); form.clearErrors(); };
const employee = computed(() => props.employees.find((e) => e.id === s.value.employee_id));
</script>

<template>
    <Head :title="isNew ? 'New salesperson' : s.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'salesperson', id: s.id }" v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :initials="s.name.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase() || '+'" :creating="isNew" title-placeholder="Salesperson name" round :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/salespeople" class="underline">Salespeople</Link> / {{ isNew ? 'New salesperson' : s.name }}</p></template>
            <template #lines>
                <RecordLine v-if="s.territory" :icon="MapPin">{{ s.territory }}</RecordLine>
                <RecordLine :icon="Briefcase">{{ s.plan ?? 'No commission plan' }} · target {{ formatMoney(Number(s.target)) }} a month</RecordLine>
                <RecordLine v-if="employee" :icon="User"><Link :href="`/employees/${employee.id}`" class="underline">Employee {{ employee.code }}</Link></RecordLine>
            </template>
            <template #status><StatusPill v-if="!isNew" :status="s.is_active ? 'active' : 'inactive'" /></template>

            <RecordSection title="Salesperson">
                <RecordField v-if="employees.length" v-model="form.employee_id" label="Employee" type="select" :options="[{ value: '', label: 'Not an employee' }, ...employees.map((e) => ({ value: String(e.id), label: `${e.name} · ${e.code}` }))]" :readonly="!canEdit" :error="form.errors.employee_id" />
                <RecordField v-model="form.territory" label="Territory" :readonly="!canEdit" />
                <RecordField v-model="form.is_active" label="Active" type="checkbox" :readonly="!canEdit" />
            </RecordSection>
            <RecordSection title="Target and commission">
                <RecordField v-model="form.monthly_target" label="Monthly target (₱)" type="number" step="0.01" :readonly="!canEdit" :error="form.errors.monthly_target" />
                <RecordField v-model="form.commission_plan_id" label="Commission plan" type="select" :options="[{ value: '', label: 'No plan' }, ...plans.map((p) => ({ value: String(p.id), label: p.name }))]" :readonly="!canEdit" :error="form.errors.commission_plan_id" />
                <p class="mt-2 text-sm"><Link href="/sales/commissions" class="underline">Commissions</Link></p>
            </RecordSection>
        </RecordSheet>
    </div>
</template>
