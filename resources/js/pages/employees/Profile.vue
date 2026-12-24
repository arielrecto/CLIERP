<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Briefcase, Mail, Phone, Plus, Tag, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney, label } from '@/lib/format';

type Entry = { id: number; kind: string; title: string; organization: string | null; period: string | null; detail: string | null; level: number | null };
type Option = { id: number; name: string };
const props = defineProps<{
    employee: Record<string, any> | null;
    canSeePay?: boolean;
    entries: Entry[];
    contributions: { sss: string; philhealth: string; pagibig: string } | null;
    options: { contacts: Option[]; contacts_enabled: boolean; departments: Option[]; managers: Option[]; users: Option[]; types: string[]; statuses: string[]; civil: string[] };
    entryKinds: string[];
}>();
const { can } = usePermissions();
// No employee yet means the blank sheet: Save hires them.
const isNew = computed(() => props.employee === null);
const BLANK = {
    id: 0, code: null, name: '', department_id: null, department: null, job_title: null, employment_type: 'regular', status: 'active', manager_id: null, manager: null, hired_on: new Date().toISOString().slice(0, 10),
    separated_on: null, work_location: null, email: null, phone: null, tags: [] as string[], user_id: null, contact_id: null, can_see_pay: props.canSeePay ?? false, image: null,
};
const e = computed<Record<string, any>>(() => props.employee ?? BLANK);
const canEdit = computed(() => can('employees.employees.manage'));
const canEditPay = computed(() => can('employees.payroll.manage'));

const tabs = computed(() => [['work', 'Work information'], ['resume', 'Resume'], ['skills', 'Skills'], ['certifications', 'Certifications'], ['personal', 'Personal'], ...(e.value.can_see_pay ? [['payroll', 'Payroll']] : [])].filter(([key]) => !isNew.value || ['work', 'personal', 'payroll'].includes(key)).map(([key, l]) => ({ key, label: l })));
const tab = ref('work');
const of = (...kinds: string[]) => props.entries.filter((x) => kinds.includes(x.kind));
const level = (n: number | null) => ((n ?? 0) >= 90 ? 'Expert' : (n ?? 0) >= 75 ? 'Advanced' : (n ?? 0) >= 60 ? 'Intermediate' : 'Beginner');
const money = (v: string | null) => formatMoney(Number(v ?? 0));
const pick = (list: Option[], none: string) => [{ value: '', label: none }, ...list.map((o) => ({ value: String(o.id), label: o.name }))];
const named = (list: string[], none?: string) => [...(none ? [{ value: '', label: none }] : []), ...list.map((t) => ({ value: t, label: label(t) }))];

const fields = () => {
    const v = e.value;
    return {
        name: v.name, department_id: v.department_id ? String(v.department_id) : '', job_title: v.job_title ?? '', employment_type: v.employment_type, status: v.status, manager_id: v.manager_id ? String(v.manager_id) : '',
        hired_on: v.hired_on, separated_on: v.separated_on ?? '', work_location: v.work_location ?? '', email: v.email ?? '', phone: v.phone ?? '', tags: (v.tags ?? []).join(', '),
        user_id: v.user_id ? String(v.user_id) : '', contact_id: v.contact_id ? String(v.contact_id) : '',
        birth_date: v.birth_date ?? '', civil_status: v.civil_status ?? '', address: v.address ?? '', emergency_name: v.emergency_name ?? '', emergency_relation: v.emergency_relation ?? '', emergency_phone: v.emergency_phone ?? '',
        monthly_wage: v.monthly_wage ?? '', tin: v.tin ?? '', sss_no: v.sss_no ?? '', philhealth_no: v.philhealth_no ?? '', pagibig_no: v.pagibig_no ?? '', bank_account: v.bank_account ?? '',
    };
};
const form = useRecordForm(() => e.value.id, fields);
form.transform((d) => {
    const out: Record<string, any> = {};
    for (const [k, val] of Object.entries(d)) out[k] = val === '' ? null : val;
    out.tags = d.tags.split(',').map((t: string) => t.trim()).filter(Boolean);
    if (!canEditPay.value) for (const k of ['monthly_wage', 'tin', 'sss_no', 'philhealth_no', 'pagibig_no', 'bank_account']) delete out[k];
    return out;
});
const save = () => (isNew.value ? form.post('/employees') : form.put(`/employees/${e.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() }));
const discard = () => { if (isNew.value) { router.visit('/employees'); return; } form.reset(); form.clearErrors(); };

const adding = ref(false);
const entry = useForm({ kind: 'experience', title: '', organization: '', period: '', detail: '', level: '' });
const addEntry = (kind: string) => { entry.reset(); entry.clearErrors(); entry.kind = kind; adding.value = true; };
const saveEntry = () => entry.transform((d) => ({ ...d, organization: d.organization || null, period: d.period || null, detail: d.detail || null, level: d.level === '' ? null : Number(d.level) }))
    .post(`/employees/${e.value.id}/entries`, { preserveScroll: true, onSuccess: () => (adding.value = false) });
const remove = (id: number) => router.delete(`/employees/${e.value.id}/entries/${id}`, { preserveScroll: true });
const kindTitle: Record<string, string> = { experience: 'Experience', education: 'Education', skill: 'Skill', certification: 'Certification' };
</script>

<template>
    <Head :title="isNew ? 'New employee' : e.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'employee', id: e.id }" v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :initials="e.name.split(' ').map((w: string) => w[0]).slice(0, 2).join('').toUpperCase() || '+'" :image="e.image ?? null" :file-owner="isNew ? null : { type: 'employee', id: e.id }" :creating="isNew" title-placeholder="Employee name" round :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/employees" class="underline">Employees</Link><template v-if="e.department"> / <Link href="/employees/departments" class="underline">{{ e.department }}</Link></template> / {{ isNew ? 'New employee' : e.name }}</p></template>
            <template #lines>
                <RecordLine :icon="Briefcase">{{ e.job_title ?? 'No position' }}<template v-if="e.department"> · {{ e.department }}</template></RecordLine>
                <RecordLine v-if="e.email" :icon="Mail">{{ e.email }}</RecordLine>
                <RecordLine v-if="e.phone" :icon="Phone">{{ e.phone }}</RecordLine>
                <RecordLine v-if="e.tags.length" :icon="Tag">{{ e.tags.join(', ') }}</RecordLine>
            </template>
            <template #status><StatusPill v-if="!isNew" :status="e.status" /><span class="text-sm text-muted-foreground tabular-nums">{{ e.code }}</span></template>

            <template v-if="tab === 'work'">
                <RecordSection title="Position">
                    <RecordField v-model="form.department_id" label="Department" type="select" :options="pick(options.departments, 'No department')" :readonly="!canEdit" :error="form.errors.department_id" />
                    <RecordField v-model="form.job_title" label="Job position" :readonly="!canEdit" />
                    <RecordField v-model="form.manager_id" label="Manager" type="select" :options="pick(options.managers, 'No manager')" :readonly="!canEdit" :error="form.errors.manager_id" />
                    <RecordField v-model="form.employment_type" label="Employee type" type="select" :options="named(options.types)" :readonly="!canEdit" />
                    <RecordField v-model="form.status" label="Status" type="select" :options="named(options.statuses)" :readonly="!canEdit" testid="f-status" />
                    <RecordField v-model="form.work_location" label="Work location" :readonly="!canEdit" />
                    <RecordField v-model="form.hired_on" label="Date hired" type="date" :readonly="!canEdit" :error="form.errors.hired_on" />
                    <RecordField v-model="form.separated_on" label="Date left" type="date" :readonly="!canEdit" :error="form.errors.separated_on" />
                </RecordSection>
                <RecordSection title="Contact and system access">
                    <RecordField v-model="form.email" label="Work email" type="email" :readonly="!canEdit" :error="form.errors.email" />
                    <RecordField v-model="form.phone" label="Phone" type="tel" :readonly="!canEdit" />
                    <RecordField v-model="form.user_id" label="User account" type="select" :options="pick(options.users, 'No account')" :readonly="!canEdit" :error="form.errors.user_id" hint="Lets this person sign in. Sales can then credit orders to them." testid="f-user" />
                    <RecordField v-if="options.contacts_enabled" v-model="form.contact_id" label="Contact record" type="select" :options="pick(options.contacts, 'Not linked')" :readonly="!canEdit" :error="form.errors.contact_id" testid="f-contact" />
                    <RecordField v-model="form.tags" label="Tags" placeholder="Comma separated" :readonly="!canEdit" />
                </RecordSection>
            </template>

            <template v-else-if="tab === 'resume'">
                <RecordSection v-for="k in ['experience', 'education']" :key="k" :title="kindTitle[k]">
                    <template #action><Button v-if="canEdit" variant="outline" size="sm" :data-testid="`add-${k}`" @click="addEntry(k)"><Plus /> Add</Button></template>
                    <ul class="grid gap-3 text-sm"><li v-for="x in of(k)" :key="x.id" class="flex items-start justify-between gap-2" :data-testid="`entry-${x.title}`">
                        <span><small class="block text-muted-foreground">{{ x.period }}</small><b>{{ x.title }}</b><span v-if="x.organization" class="block">{{ x.organization }}</span><em v-if="x.detail" class="block text-muted-foreground">{{ x.detail }}</em></span>
                        <Button v-if="canEdit" variant="ghost" size="icon" :aria-label="`Remove ${x.title}`" @click="remove(x.id)"><Trash2 class="size-4" /></Button></li>
                        <li v-if="!of(k).length" class="text-muted-foreground">Nothing added yet.</li></ul>
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'skills'" title="Skills">
                <template #action><Button v-if="canEdit" variant="outline" size="sm" data-testid="add-skill" @click="addEntry('skill')"><Plus /> Add skill</Button></template>
                <ul class="grid gap-3 text-sm"><li v-for="x in of('skill')" :key="x.id" class="grid grid-cols-[minmax(110px,200px)_1fr_auto_auto] items-center gap-3" :data-testid="`entry-${x.title}`">
                    <span><b>{{ x.title }}</b><small v-if="x.organization" class="block text-muted-foreground">{{ x.organization }}</small></span>
                    <div class="h-2.5 overflow-hidden rounded-full bg-muted"><i class="block h-full rounded-full bg-primary/70" :style="{ width: `${x.level ?? 0}%` }" /></div>
                    <small class="text-muted-foreground">{{ level(x.level) }}</small>
                    <Button v-if="canEdit" variant="ghost" size="icon" :aria-label="`Remove ${x.title}`" @click="remove(x.id)"><Trash2 class="size-4" /></Button></li>
                    <li v-if="!of('skill').length" class="text-muted-foreground">No skills recorded.</li></ul>
            </RecordSection>

            <RecordSection v-else-if="tab === 'certifications'" title="Certifications and licenses">
                <template #action><Button v-if="canEdit" variant="outline" size="sm" data-testid="add-certification" @click="addEntry('certification')"><Plus /> Add certificate</Button></template>
                <ul class="grid gap-2 text-sm"><li v-for="x in of('certification')" :key="x.id" class="flex items-center justify-between gap-2 rounded-xl border px-4 py-2" :data-testid="`entry-${x.title}`">
                    <span><b>{{ x.title }}</b><span class="text-muted-foreground"> · {{ x.organization ?? 'Issuer not recorded' }}<template v-if="x.period"> · {{ x.period }}</template></span></span>
                    <Button v-if="canEdit" variant="ghost" size="icon" :aria-label="`Remove ${x.title}`" @click="remove(x.id)"><Trash2 class="size-4" /></Button></li>
                    <li v-if="!of('certification').length" class="text-muted-foreground">No certifications on file.</li></ul>
            </RecordSection>

            <template v-else-if="tab === 'personal'">
                <RecordSection title="Personal details">
                    <RecordField v-model="form.birth_date" label="Date of birth" type="date" :readonly="!canEdit" :error="form.errors.birth_date" />
                    <RecordField v-model="form.civil_status" label="Civil status" type="select" :options="named(options.civil, 'Not set')" :readonly="!canEdit" />
                    <RecordField v-model="form.address" label="Address" type="textarea" :readonly="!canEdit" />
                </RecordSection>
                <RecordSection title="Emergency contact">
                    <RecordField v-model="form.emergency_name" label="Name" :readonly="!canEdit" />
                    <RecordField v-model="form.emergency_relation" label="Relationship" :readonly="!canEdit" />
                    <RecordField v-model="form.emergency_phone" label="Phone" type="tel" :readonly="!canEdit" />
                </RecordSection>
            </template>

            <template v-else-if="tab === 'payroll' && e.can_see_pay">
                <RecordSection title="Pay">
                    <RecordField v-model="form.monthly_wage" label="Basic salary per month" type="number" step="0.01" :readonly="!canEditPay" :error="form.errors.monthly_wage" testid="f-wage" />
                    <RecordField :model-value="money(form.monthly_wage)" label="13th month pay" readonly />
                    <RecordField v-model="form.bank_account" label="Bank account" :readonly="!canEditPay" />
                </RecordSection>
                <RecordSection title="Employee share of contributions (estimate per month)">
                    <template v-if="contributions">
                        <RecordField :model-value="money(contributions.sss)" label="SSS" readonly testid="sss" />
                        <RecordField :model-value="money(contributions.philhealth)" label="PhilHealth" readonly />
                        <RecordField :model-value="money(contributions.pagibig)" label="Pag-IBIG" readonly />
                    </template>
                    <p class="mt-2 text-xs text-muted-foreground">A guide only. Rates and ceilings change by law, so check them before running payroll. Save to refresh the estimate after changing the salary.</p>
                </RecordSection>
                <RecordSection title="Government numbers">
                    <RecordField v-model="form.tin" label="TIN" :readonly="!canEditPay" />
                    <RecordField v-model="form.sss_no" label="SSS no." :readonly="!canEditPay" />
                    <RecordField v-model="form.philhealth_no" label="PhilHealth no." :readonly="!canEditPay" />
                    <RecordField v-model="form.pagibig_no" label="Pag-IBIG MID" :readonly="!canEditPay" />
                </RecordSection>
            </template>
        </RecordSheet>

        <Dialog v-model:open="adding">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Add {{ kindTitle[entry.kind]?.toLowerCase() }}</DialogTitle><DialogDescription>It shows on this profile straight away.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveEntry">
                    <FormField :label="entry.kind === 'skill' ? 'Skill' : entry.kind === 'certification' ? 'Certificate' : entry.kind === 'education' ? 'Course' : 'Position'" for="en-title" :error="entry.errors.title"><Input id="en-title" v-model="entry.title" required /></FormField>
                    <FormField :label="entry.kind === 'skill' ? 'Group' : entry.kind === 'certification' ? 'Issued by' : entry.kind === 'education' ? 'School' : 'Employer'" for="en-org"><Input id="en-org" v-model="entry.organization" /></FormField>
                    <FormField v-if="entry.kind !== 'skill'" :label="entry.kind === 'certification' ? 'Year' : 'Period'" for="en-period"><Input id="en-period" v-model="entry.period" placeholder="2017 – now" /></FormField>
                    <FormField v-if="entry.kind === 'skill'" label="Level (0 to 100)" for="en-level" :error="entry.errors.level"><Input id="en-level" v-model="entry.level" type="number" min="0" max="100" /></FormField>
                    <FormField v-if="entry.kind === 'experience' || entry.kind === 'education'" label="Notes" for="en-detail"><Input id="en-detail" v-model="entry.detail" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="adding = false">Cancel</Button><Button type="submit" :disabled="entry.processing" data-testid="save-entry">Add</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

    </div>
</template>
