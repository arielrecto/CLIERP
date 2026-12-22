<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Briefcase, Building2, Crown, Plus, Users } from '@lucide/vue';
import FormField from '@/components/foundation/FormField.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
import { usePermissions } from '@/composables/usePermissions';

type Department = { id: number; name: string; division: string | null; manager_id: number | null; manager: string | null; head: number; open_positions: number; responsibilities: string | null; is_active: boolean };
defineProps<{ kpis: { departments: number; employees: number; open_positions: number; largest: string | null }; departments: Department[]; managers: { id: number; name: string }[] }>();
const { can } = usePermissions();

const { open, editing, form, openForm, submit } = useFormDialog<Department, Record<string, any>>(
    { create: '/employees/departments', update: (d) => `/employees/departments/${d.id}` },
    (d) => ({ name: d?.name ?? '', division: d?.division ?? '', manager_id: d?.manager_id ? String(d.manager_id) : '', open_positions: d?.open_positions ?? 0, responsibilities: d?.responsibilities ?? '', is_active: d?.is_active ?? true }),
);
form.transform((d) => ({ ...d, division: d.division || null, manager_id: d.manager_id || null, responsibilities: d.responsibilities || null }));
</script>

<template>
    <Head title="Departments" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Departments" description="Who runs each team, how many people are in it and where hiring is open.">
            <Button v-if="can('employees.departments.manage')" data-testid="new-department" @click="openForm(null)"><Plus /> New department</Button>
        </PageHeader>

        <KpiRow>
            <KpiCard :icon="Building2" :value="String(kpis.departments)" label="Departments" />
            <KpiCard :icon="Users" :value="String(kpis.employees)" label="Employees" tone="pink" />
            <KpiCard :icon="Briefcase" :value="String(kpis.open_positions)" label="Open positions" />
            <KpiCard :icon="Crown" :value="kpis.largest ?? '—'" label="Largest department" tone="pink" />
        </KpiRow>

        <p v-if="!departments.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">No departments yet.</p>
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="d in departments" :key="d.id" class="grid content-start gap-2 rounded-2xl border bg-card p-5" :data-testid="`department-${d.name}`">
                <div class="flex items-start justify-between gap-2"><h2 class="font-heading text-lg font-semibold">{{ d.name }}</h2><StatusPill :status="d.is_active ? 'active' : 'inactive'" /></div>
                <p class="text-sm text-muted-foreground">{{ d.division ?? 'No division' }} · Managed by <Link v-if="d.manager_id" :href="`/employees/${d.manager_id}`" class="underline">{{ d.manager }}</Link><template v-else>no one yet</template></p>
                <p class="text-sm">{{ d.responsibilities ?? 'No description yet.' }}</p>
                <div class="mt-1 flex items-center justify-between text-sm"><span><b class="tabular-nums">{{ d.head }}</b> employees · <b class="tabular-nums">{{ d.open_positions }}</b> open</span>
                    <Button v-if="can('employees.departments.manage')" variant="outline" size="sm" @click="openForm(d)">Edit</Button></div>
            </article>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader><DialogTitle>{{ editing ? 'Edit department' : 'New department' }}</DialogTitle><DialogDescription>Employees pick a department on their profile.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Name" for="d-name" :error="form.errors.name"><Input id="d-name" v-model="form.name" required /></FormField>
                    <FormField label="Division" for="d-div" :error="form.errors.division"><Input id="d-div" v-model="form.division" placeholder="Finance, Operations, Commercial…" /></FormField>
                    <FormField label="Manager" for="d-mgr" :error="form.errors.manager_id"><NativeSelect id="d-mgr" v-model="form.manager_id" :options="[{ value: '', label: 'No manager' }, ...managers.map((m) => ({ value: String(m.id), label: m.name }))]" /></FormField>
                    <FormField label="Open positions" for="d-open" :error="form.errors.open_positions"><Input id="d-open" v-model="form.open_positions" type="number" min="0" /></FormField>
                    <FormField label="Responsibilities" for="d-resp" :error="form.errors.responsibilities"><Input id="d-resp" v-model="form.responsibilities" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-department">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
