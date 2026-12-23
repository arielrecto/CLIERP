<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, CalendarOff, KeyRound, Plus, Users } from '@lucide/vue';
import { ref } from 'vue';
import BarList from '@/components/foundation/BarList.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import ViewToggle from '@/components/foundation/ViewToggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { formatDate, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Row = { id: number; code: string; name: string; job_title: string | null; department: string | null; type: string; status: string; hired_on: string; has_access: boolean };
const props = defineProps<{
    filters: { q: string; department: number | null };
    kpis: { employees: number; departments: number; with_access: number; on_leave: number };
    headcount: { id: number; name: string; count: number }[];
    employees: Paginated<Row>;
    options: { departments: { id: number; name: string }[]; managers: { id: number; name: string }[]; types: string[] };
}>();
const { can } = usePermissions();
const mode = useViewMode('employees');
const search = ref(props.filters.q);
const department = ref(props.filters.department ? String(props.filters.department) : '');
const run = () => router.get('/employees', { q: search.value || undefined, department: department.value || undefined }, { preserveState: true, replace: true });
const initials = (name: string) => name.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase();
const biggest = Math.max(1, ...props.headcount.map((h) => h.count));

</script>

<template>
    <Head title="Employees" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Employees" description="Everyone who works for the company, with profile, pay details and system access.">
            <ViewToggle v-model="mode" />
            <Button v-if="can('employees.employees.manage')" as-child><Link href="/employees/create" data-testid="new-employee"><Plus /> New employee</Link></Button>
        </PageHeader>

        <KpiRow>
            <KpiCard :icon="Users" :value="String(kpis.employees)" label="Employees" testid="kpi-employees" />
            <KpiCard :icon="Building2" :value="String(kpis.departments)" label="Departments" tone="pink" />
            <KpiCard :icon="KeyRound" :value="String(kpis.with_access)" label="With system access" note="Linked to a user account" />
            <KpiCard :icon="CalendarOff" :value="String(kpis.on_leave)" label="On leave" tone="pink" />
        </KpiRow>

        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <input v-model="search" type="search" aria-label="Search employees" placeholder="Search name, number or position…" class="h-9 w-64 rounded-md border bg-card px-3 text-sm">
            <select v-model="department" aria-label="Filter by department" class="h-9 rounded-md border bg-card px-3 text-sm" @change="run">
                <option value="">All departments</option>
                <option v-for="d in options.departments" :key="d.id" :value="String(d.id)">{{ d.name }}</option>
            </select>
        </form>

        <p v-if="!employees.data.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">No employees found.</p>
        <div v-else-if="mode === 'table'" class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">No.</th><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Department</th><th class="p-3 font-medium">Position</th><th class="p-3 font-medium">Type</th><th class="p-3 font-medium">Hired</th><th class="p-3 font-medium">Status</th></tr></thead>
                <tbody>
                    <tr v-for="e in employees.data" :key="e.id" class="border-b last:border-0" data-testid="employee-row">
                        <td class="p-3 tabular-nums">{{ e.code }}</td>
                        <td class="p-3 font-medium"><Link :href="`/employees/${e.id}`" class="hover:underline">{{ e.name }}</Link></td>
                        <td class="p-3">{{ e.department ?? '—' }}</td><td class="p-3">{{ e.job_title ?? '—' }}</td><td class="p-3">{{ label(e.type) }}</td><td class="p-3">{{ formatDate(e.hired_on) }}</td>
                        <td class="p-3"><StatusPill :status="e.status" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Link v-for="e in employees.data" :key="e.id" :href="`/employees/${e.id}`" class="flex items-center gap-4 min-w-0 rounded-2xl border bg-card p-5 hover:bg-accent/40" data-testid="employee-row">
                <span class="grid size-14 shrink-0 place-items-center rounded-full bg-[#F3E1E6] text-lg font-semibold text-[#8a4b5c] dark:bg-[#4a3139] dark:text-[#e9c9d2]">{{ initials(e.name) }}</span>
                <span class="min-w-0"><b class="block truncate">{{ e.name }}</b><span class="block truncate text-sm text-muted-foreground">{{ e.job_title ?? 'No position' }}</span><span class="block truncate text-xs text-muted-foreground">{{ e.department ?? 'No department' }} · {{ label(e.type) }}</span></span>
            </Link>
        </div>
        <Pagination :page="employees" />

        <SectionCard title="Headcount by department" subtitle="Everyone who has not resigned">
            <BarList :rows="headcount.map((h) => ({ label: h.name, value: h.count, text: String(h.count) }))" :max="biggest" />
            <p v-if="!headcount.length" class="text-sm text-muted-foreground">Add departments to see headcount.</p>
        </SectionCard>

    </div>
</template>
