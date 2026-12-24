<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Briefcase, Building2, User } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';

type Dept = { id: number; name: string; division: string | null; manager_id: number | null; manager: string | null; open_positions: number; responsibilities: string | null; is_active: boolean; staff: { id: number; code: string; name: string; job_title: string | null }[] };
const props = defineProps<{ department: Dept | null; managers: { id: number; name: string }[] }>();
const { can } = usePermissions();
// No department yet means the blank sheet: Save adds it.
const isNew = computed(() => props.department === null);
const BLANK: Dept = { id: 0, name: '', division: null, manager_id: null, manager: null, open_positions: 0, responsibilities: null, is_active: true, staff: [] };
const d = computed(() => props.department ?? BLANK);
const canEdit = computed(() => can('employees.departments.manage'));
const tabs = computed(() => (isNew.value ? [{ key: 'general', label: 'General' }] : [{ key: 'general', label: 'General' }, { key: 'people', label: 'People' }]));
const tab = ref('general');

const fields = () => ({ name: d.value.name, division: d.value.division ?? '', manager_id: d.value.manager_id ? String(d.value.manager_id) : '', open_positions: String(d.value.open_positions), responsibilities: d.value.responsibilities ?? '', is_active: d.value.is_active });
const form = useRecordForm(() => d.value.id, fields);
form.transform((x) => ({ ...x, division: x.division || null, manager_id: x.manager_id || null, responsibilities: x.responsibilities || null }));

const save = () => (isNew.value ? form.post('/employees/departments') : form.put(`/employees/departments/${d.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() }));
const discard = () => { if (isNew.value) { router.visit('/employees/departments'); return; } form.reset(); form.clearErrors(); };
</script>

<template>
    <Head :title="isNew ? 'New department' : d.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'department', id: d.id }" v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :initials="d.name.slice(0, 2).toUpperCase() || '+'" :creating="isNew" title-placeholder="Department name" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/employees/departments" class="underline">Departments</Link> / {{ isNew ? 'New department' : d.name }}</p></template>
            <template #lines>
                <RecordLine :icon="Building2">{{ d.division ?? 'No division' }}</RecordLine>
                <RecordLine :icon="User"><Link v-if="d.manager_id" :href="`/employees/${d.manager_id}`" class="underline">{{ d.manager }}</Link><template v-else>No manager yet</template></RecordLine>
                <RecordLine :icon="Briefcase">{{ d.staff.length }} employees · {{ d.open_positions }} open positions</RecordLine>
            </template>
            <template #status><StatusPill v-if="!isNew" :status="d.is_active ? 'active' : 'inactive'" /></template>

            <template v-if="tab === 'general'">
                <RecordSection title="Department">
                    <RecordField v-model="form.division" label="Division" placeholder="Finance, Operations, Commercial…" :readonly="!canEdit" :error="form.errors.division" />
                    <RecordField v-model="form.manager_id" label="Manager" type="select" :options="[{ value: '', label: 'No manager' }, ...managers.map((m) => ({ value: String(m.id), label: m.name }))]" :readonly="!canEdit" :error="form.errors.manager_id" />
                    <RecordField v-model="form.open_positions" label="Open positions" type="number" :readonly="!canEdit" :error="form.errors.open_positions" />
                    <RecordField v-model="form.responsibilities" label="Responsibilities" type="textarea" :readonly="!canEdit" :error="form.errors.responsibilities" />
                    <RecordField v-model="form.is_active" label="Active" type="checkbox" :readonly="!canEdit" />
                </RecordSection>
            </template>
            <RecordSection v-else title="People in this department">
                <ul class="grid gap-2 text-base sm:grid-cols-2"><li v-for="e in d.staff" :key="e.id"><Link :href="`/employees/${e.id}`" class="block rounded-xl border px-4 py-2 hover:bg-accent/40"><b>{{ e.name }}</b><small class="block text-muted-foreground">{{ e.code }} · {{ e.job_title ?? 'No position' }}</small></Link></li>
                    <li v-if="!d.staff.length" class="text-muted-foreground">No one yet.</li></ul>
            </RecordSection>
        </RecordSheet>
    </div>
</template>
