<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Mail, Pencil, Phone, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatDate, formatMoney, label } from '@/lib/format';

type Entry = { id: number; kind: string; title: string; organization: string | null; period: string | null; detail: string | null; level: number | null };
type Option = { id: number; name: string };
const props = defineProps<{
    employee: Record<string, any>;
    entries: Entry[];
    contributions: { sss: string; philhealth: string; pagibig: string } | null;
    options: { contacts: Option[]; contacts_enabled: boolean; departments: Option[]; managers: Option[]; users: Option[]; types: string[]; statuses: string[]; civil: string[] };
    entryKinds: string[];
}>();
const { can } = usePermissions();
const e = computed(() => props.employee);

const tabs = computed(() => [['work', 'Work information'], ['resume', 'Resume'], ['skills', 'Skills'], ['certifications', 'Certifications'], ['personal', 'Personal'], ...(e.value.can_see_pay ? [['payroll', 'Payroll']] : [])]);
const tab = ref('work');
const of = (...kinds: string[]) => props.entries.filter((x) => kinds.includes(x.kind));
const level = (n: number | null) => ((n ?? 0) >= 90 ? 'Expert' : (n ?? 0) >= 75 ? 'Advanced' : (n ?? 0) >= 60 ? 'Intermediate' : 'Beginner');
const years = (iso: string) => { const y = (Date.now() - new Date(iso).getTime()) / 31557600000; return y < 1 ? `${Math.max(0, Math.round(y * 12))} months` : `${Math.floor(y)} years`; };
const money = (v: string | null) => formatMoney(Number(v ?? 0));
const pick = (list: Option[], none: string) => [{ value: '', label: none }, ...list.map((o) => ({ value: String(o.id), label: o.name }))];

const editing = ref(false);
const form = useForm({
    name: '', department_id: '', job_title: '', employment_type: 'regular', status: 'active', manager_id: '', hired_on: '', separated_on: '', work_location: '', email: '', phone: '', tags: '', user_id: '', contact_id: '',
    birth_date: '', civil_status: '', address: '', emergency_name: '', emergency_relation: '', emergency_phone: '',
    monthly_wage: '', tin: '', sss_no: '', philhealth_no: '', pagibig_no: '', bank_account: '',
});
const openEdit = () => {
    const v = e.value;
    form.clearErrors();
    form.defaults({
        name: v.name, department_id: v.department_id ? String(v.department_id) : '', job_title: v.job_title ?? '', employment_type: v.employment_type, status: v.status, manager_id: v.manager_id ? String(v.manager_id) : '',
        hired_on: v.hired_on, separated_on: v.separated_on ?? '', work_location: v.work_location ?? '', email: v.email ?? '', phone: v.phone ?? '', tags: (v.tags ?? []).join(', '), user_id: v.user_id ? String(v.user_id) : '', contact_id: v.contact_id ? String(v.contact_id) : '',
        birth_date: v.birth_date ?? '', civil_status: v.civil_status ?? '', address: v.address ?? '', emergency_name: v.emergency_name ?? '', emergency_relation: v.emergency_relation ?? '', emergency_phone: v.emergency_phone ?? '',
        monthly_wage: v.monthly_wage ?? '', tin: v.tin ?? '', sss_no: v.sss_no ?? '', philhealth_no: v.philhealth_no ?? '', pagibig_no: v.pagibig_no ?? '', bank_account: v.bank_account ?? '',
    }).reset();
    editing.value = true;
};
const save = () => form.transform((d) => {
    const out: Record<string, any> = {};
    for (const [k, val] of Object.entries(d)) out[k] = val === '' ? null : val;
    out.tags = d.tags.split(',').map((t) => t.trim()).filter(Boolean);
    if (!can('employees.payroll.manage')) for (const k of ['monthly_wage', 'tin', 'sss_no', 'philhealth_no', 'pagibig_no', 'bank_account']) delete out[k];
    return out;
}).put(`/employees/${e.value.id}`, { preserveScroll: true, onSuccess: () => (editing.value = false) });

const adding = ref(false);
const entry = useForm({ kind: 'experience', title: '', organization: '', period: '', detail: '', level: '' });
const addEntry = (kind: string) => { entry.reset(); entry.clearErrors(); entry.kind = kind; adding.value = true; };
const saveEntry = () => entry.transform((d) => ({ ...d, organization: d.organization || null, period: d.period || null, detail: d.detail || null, level: d.level === '' ? null : Number(d.level) }))
    .post(`/employees/${e.value.id}/entries`, { preserveScroll: true, onSuccess: () => (adding.value = false) });
const remove = (id: number) => router.delete(`/employees/${e.value.id}/entries/${id}`, { preserveScroll: true });
const kindTitle: Record<string, string> = { experience: 'Experience', education: 'Education', skill: 'Skill', certification: 'Certification' };
</script>

<template>
    <Head :title="e.name" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <p class="text-sm text-muted-foreground"><Link href="/employees" class="underline">Employees</Link><template v-if="e.department"> / <Link href="/employees/departments" class="underline">{{ e.department }}</Link></template> / {{ e.name }}</p>

        <header class="flex flex-wrap items-center gap-4 rounded-2xl border bg-card p-5">
            <span class="grid size-20 shrink-0 place-items-center rounded-full bg-[#F3E1E6] text-2xl font-semibold text-[#8a4b5c] dark:bg-[#4a3139] dark:text-[#e9c9d2]">{{ e.name.split(' ').map((w: string) => w[0]).slice(0, 2).join('').toUpperCase() }}</span>
            <div class="min-w-0 flex-1">
                <h1 class="font-heading text-2xl font-semibold" data-testid="employee-name">{{ e.name }}</h1>
                <p class="text-sm text-muted-foreground">{{ e.job_title ?? 'No position' }}<template v-if="e.department"> · {{ e.department }}</template></p>
                <p v-if="e.email" class="mt-1 flex items-center gap-1.5 text-sm"><Mail class="size-4" /> {{ e.email }}</p>
                <p v-if="e.phone" class="flex items-center gap-1.5 text-sm"><Phone class="size-4" /> {{ e.phone }}</p>
                <p v-if="e.tags.length" class="mt-2 flex flex-wrap gap-1.5"><span v-for="t in e.tags" :key="t" class="rounded-full bg-muted px-2.5 py-0.5 text-xs">{{ t }}</span></p>
            </div>
            <div class="grid justify-items-end gap-2"><StatusPill :status="e.status" /><span class="text-sm text-muted-foreground tabular-nums">{{ e.code }}</span>
                <Button v-if="can('employees.employees.manage')" variant="outline" size="sm" data-testid="edit-employee" @click="openEdit"><Pencil /> Edit</Button></div>
        </header>

        <div class="flex flex-wrap gap-1.5" role="tablist" aria-label="Profile">
            <button v-for="[k, l] in tabs" :key="k" type="button" role="tab" :aria-selected="tab === k" :data-testid="`tab-${k}`" class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm transition-colors" :class="tab === k ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent'" @click="tab = k">{{ l }}</button>
        </div>

        <div v-if="tab === 'work'" class="grid gap-4 md:grid-cols-2">
            <SectionCard title="Position"><dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Department</dt><dd>{{ e.department ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Job position</dt><dd>{{ e.job_title ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Manager</dt><dd><Link v-if="e.manager_id" :href="`/employees/${e.manager_id}`" class="underline">{{ e.manager }}</Link><template v-else>—</template></dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Employee type</dt><dd>{{ label(e.employment_type) }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Work location</dt><dd>{{ e.work_location ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Date hired</dt><dd>{{ formatDate(e.hired_on) }} · {{ years(e.hired_on) }}</dd></div>
                <div v-if="e.separated_on" class="flex justify-between gap-4"><dt class="text-muted-foreground">Date left</dt><dd>{{ formatDate(e.separated_on) }}</dd></div>
            </dl></SectionCard>
            <SectionCard title="System access"><dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">User account</dt><dd data-testid="linked-user">{{ options.users.find((u) => u.id === e.user_id)?.name ?? 'None' }}</dd></div>
                <div v-if="options.contacts_enabled" class="flex justify-between gap-4"><dt class="text-muted-foreground">Contact record</dt><dd data-testid="linked-contact"><Link v-if="e.contact_id" href="/contacts" class="underline">{{ options.contacts.find((c) => c.id === e.contact_id)?.name ?? 'Open in Contacts' }}</Link><template v-else>None</template></dd></div>
            </dl><p class="mt-3 text-sm text-muted-foreground">Link a user on Edit so this person can sign in. Sales can then credit their orders to them.</p></SectionCard>
        </div>

        <div v-else-if="tab === 'resume'" class="grid gap-4 md:grid-cols-2">
            <SectionCard v-for="k in ['experience', 'education']" :key="k" :title="kindTitle[k]">
                <ul class="grid gap-3 text-sm"><li v-for="x in of(k)" :key="x.id" class="flex items-start justify-between gap-2" :data-testid="`entry-${x.title}`">
                    <span><small class="block text-muted-foreground">{{ x.period }}</small><b>{{ x.title }}</b><span v-if="x.organization" class="block">{{ x.organization }}</span><em v-if="x.detail" class="block text-muted-foreground">{{ x.detail }}</em></span>
                    <Button v-if="can('employees.employees.manage')" variant="ghost" size="icon" :aria-label="`Remove ${x.title}`" @click="remove(x.id)"><Trash2 class="size-4" /></Button></li>
                    <li v-if="!of(k).length" class="text-muted-foreground">Nothing added yet.</li></ul>
                <Button v-if="can('employees.employees.manage')" variant="outline" size="sm" class="mt-3" :data-testid="`add-${k}`" @click="addEntry(k)"><Plus /> Add</Button>
            </SectionCard>
        </div>

        <SectionCard v-else-if="tab === 'skills'" title="Skills">
            <ul class="grid gap-3 text-sm"><li v-for="x in of('skill')" :key="x.id" class="grid grid-cols-[minmax(110px,200px)_1fr_auto_auto] items-center gap-3" :data-testid="`entry-${x.title}`">
                <span><b>{{ x.title }}</b><small v-if="x.organization" class="block text-muted-foreground">{{ x.organization }}</small></span>
                <div class="h-2.5 overflow-hidden rounded-full bg-muted"><i class="block h-full rounded-full bg-primary/70" :style="{ width: `${x.level ?? 0}%` }" /></div>
                <small class="text-muted-foreground">{{ level(x.level) }}</small>
                <Button v-if="can('employees.employees.manage')" variant="ghost" size="icon" :aria-label="`Remove ${x.title}`" @click="remove(x.id)"><Trash2 class="size-4" /></Button></li>
                <li v-if="!of('skill').length" class="text-muted-foreground">No skills recorded.</li></ul>
            <Button v-if="can('employees.employees.manage')" variant="outline" size="sm" class="mt-3" data-testid="add-skill" @click="addEntry('skill')"><Plus /> Add skill</Button>
        </SectionCard>

        <SectionCard v-else-if="tab === 'certifications'" title="Certifications and licenses">
            <ul class="grid gap-2 text-sm"><li v-for="x in of('certification')" :key="x.id" class="flex items-center justify-between gap-2 rounded-xl border px-4 py-2" :data-testid="`entry-${x.title}`">
                <span><b>{{ x.title }}</b><span class="text-muted-foreground"> · {{ x.organization ?? 'Issuer not recorded' }}<template v-if="x.period"> · {{ x.period }}</template></span></span>
                <Button v-if="can('employees.employees.manage')" variant="ghost" size="icon" :aria-label="`Remove ${x.title}`" @click="remove(x.id)"><Trash2 class="size-4" /></Button></li>
                <li v-if="!of('certification').length" class="text-muted-foreground">No certifications on file.</li></ul>
            <Button v-if="can('employees.employees.manage')" variant="outline" size="sm" class="mt-3" data-testid="add-certification" @click="addEntry('certification')"><Plus /> Add certificate</Button>
        </SectionCard>

        <div v-else-if="tab === 'personal'" class="grid gap-4 md:grid-cols-2">
            <SectionCard title="Personal details"><dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Date of birth</dt><dd>{{ e.birth_date ? formatDate(e.birth_date) : '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Civil status</dt><dd>{{ e.civil_status ? label(e.civil_status) : '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Address</dt><dd class="text-right">{{ e.address ?? '—' }}</dd></div>
            </dl></SectionCard>
            <SectionCard title="Emergency contact"><dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Name</dt><dd>{{ e.emergency_name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Relationship</dt><dd>{{ e.emergency_relation ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Phone</dt><dd>{{ e.emergency_phone ?? '—' }}</dd></div>
            </dl></SectionCard>
        </div>

        <div v-else-if="tab === 'payroll' && e.can_see_pay" class="grid gap-4 md:grid-cols-2" data-testid="payroll-tab">
            <SectionCard title="Pay"><dl class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Basic salary</dt><dd class="tabular-nums" data-testid="wage">{{ money(e.monthly_wage) }} / month</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">13th month pay</dt><dd class="tabular-nums">{{ money(e.monthly_wage) }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Bank account</dt><dd>{{ e.bank_account ?? '—' }}</dd></div>
            </dl></SectionCard>
            <SectionCard title="Employee share of contributions" subtitle="Estimate per month"><dl v-if="contributions" class="grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">SSS</dt><dd class="tabular-nums" data-testid="sss">{{ money(contributions.sss) }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">PhilHealth</dt><dd class="tabular-nums">{{ money(contributions.philhealth) }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Pag-IBIG</dt><dd class="tabular-nums">{{ money(contributions.pagibig) }}</dd></div>
            </dl><p class="mt-3 text-xs text-muted-foreground">A guide only. Rates and ceilings change by law, so check them before running payroll.</p></SectionCard>
            <SectionCard title="Government numbers" class="md:col-span-2"><dl class="grid gap-2 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">TIN</dt><dd>{{ e.tin ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">SSS no.</dt><dd>{{ e.sss_no ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">PhilHealth no.</dt><dd>{{ e.philhealth_no ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted-foreground">Pag-IBIG MID</dt><dd>{{ e.pagibig_no ?? '—' }}</dd></div>
            </dl></SectionCard>
        </div>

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

        <Dialog v-model:open="editing">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>Edit {{ e.name }}</DialogTitle><DialogDescription>Pay and government numbers show only for people allowed to manage payroll data.</DialogDescription></DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                    <FormField label="Full name" for="x-name" :error="form.errors.name" class="sm:col-span-2"><Input id="x-name" v-model="form.name" required /></FormField>
                    <FormField label="Department" for="x-dept" :error="form.errors.department_id"><NativeSelect id="x-dept" v-model="form.department_id" :options="pick(options.departments, 'No department')" /></FormField>
                    <FormField label="Job position" for="x-title" :error="form.errors.job_title"><Input id="x-title" v-model="form.job_title" /></FormField>
                    <FormField label="Employee type" for="x-type"><NativeSelect id="x-type" v-model="form.employment_type" :options="options.types.map((t) => ({ value: t, label: label(t) }))" /></FormField>
                    <FormField label="Status" for="x-status"><NativeSelect id="x-status" v-model="form.status" :options="options.statuses.map((t) => ({ value: t, label: label(t) }))" /></FormField>
                    <FormField label="Manager" for="x-mgr" :error="form.errors.manager_id"><NativeSelect id="x-mgr" v-model="form.manager_id" :options="pick(options.managers, 'No manager')" /></FormField>
                    <FormField label="User account" for="x-user" :error="form.errors.user_id"><NativeSelect id="x-user" v-model="form.user_id" :options="pick(options.users, 'No account')" /></FormField>
                    <FormField v-if="options.contacts_enabled" label="Contact record" for="x-contact" :error="form.errors.contact_id"><NativeSelect id="x-contact" v-model="form.contact_id" :options="pick(options.contacts, 'Not linked')" /></FormField>
                    <FormField label="Date hired" for="x-hired" :error="form.errors.hired_on"><Input id="x-hired" v-model="form.hired_on" type="date" required /></FormField>
                    <FormField label="Date left" for="x-left" :error="form.errors.separated_on"><Input id="x-left" v-model="form.separated_on" type="date" /></FormField>
                    <FormField label="Work location" for="x-loc"><Input id="x-loc" v-model="form.work_location" /></FormField>
                    <FormField label="Tags (comma separated)" for="x-tags"><Input id="x-tags" v-model="form.tags" /></FormField>
                    <FormField label="Work email" for="x-email" :error="form.errors.email"><Input id="x-email" v-model="form.email" type="email" /></FormField>
                    <FormField label="Phone" for="x-phone"><Input id="x-phone" v-model="form.phone" /></FormField>
                    <FormField label="Date of birth" for="x-birth" :error="form.errors.birth_date"><Input id="x-birth" v-model="form.birth_date" type="date" /></FormField>
                    <FormField label="Civil status" for="x-civil"><NativeSelect id="x-civil" v-model="form.civil_status" :options="[{ value: '', label: 'Not set' }, ...options.civil.map((t) => ({ value: t, label: label(t) }))]" /></FormField>
                    <FormField label="Address" for="x-addr" class="sm:col-span-2"><Input id="x-addr" v-model="form.address" /></FormField>
                    <FormField label="Emergency contact" for="x-en"><Input id="x-en" v-model="form.emergency_name" /></FormField>
                    <FormField label="Relationship" for="x-er"><Input id="x-er" v-model="form.emergency_relation" /></FormField>
                    <FormField label="Emergency phone" for="x-ep"><Input id="x-ep" v-model="form.emergency_phone" /></FormField>
                    <template v-if="can('employees.payroll.manage')">
                        <FormField label="Monthly salary" for="x-wage" :error="form.errors.monthly_wage"><Input id="x-wage" v-model="form.monthly_wage" type="number" step="0.01" min="0" /></FormField>
                        <FormField label="Bank account" for="x-bank"><Input id="x-bank" v-model="form.bank_account" /></FormField>
                        <FormField label="TIN" for="x-tin"><Input id="x-tin" v-model="form.tin" /></FormField>
                        <FormField label="SSS no." for="x-sss"><Input id="x-sss" v-model="form.sss_no" /></FormField>
                        <FormField label="PhilHealth no." for="x-ph"><Input id="x-ph" v-model="form.philhealth_no" /></FormField>
                        <FormField label="Pag-IBIG MID" for="x-pi"><Input id="x-pi" v-model="form.pagibig_no" /></FormField>
                    </template>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="editing = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-profile">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
