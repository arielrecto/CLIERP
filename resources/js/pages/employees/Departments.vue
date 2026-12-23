<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Briefcase, Building2, Crown, Plus, Users } from '@lucide/vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';

type Department = { id: number; name: string; division: string | null; manager_id: number | null; manager: string | null; head: number; open_positions: number; responsibilities: string | null; is_active: boolean };
defineProps<{ kpis: { departments: number; employees: number; open_positions: number; largest: string | null }; departments: Department[]; managers: { id: number; name: string }[] }>();
const { can } = usePermissions();

</script>

<template>
    <Head title="Departments" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Departments" description="Who runs each team, how many people are in it and where hiring is open.">
            <Button v-if="can('employees.departments.manage')" as-child><Link href="/employees/departments/create" data-testid="new-department"><Plus /> New department</Link></Button>
        </PageHeader>

        <KpiRow>
            <KpiCard :icon="Building2" :value="String(kpis.departments)" label="Departments" />
            <KpiCard :icon="Users" :value="String(kpis.employees)" label="Employees" tone="pink" />
            <KpiCard :icon="Briefcase" :value="String(kpis.open_positions)" label="Open positions" />
            <KpiCard :icon="Crown" :value="kpis.largest ?? '—'" label="Largest department" tone="pink" />
        </KpiRow>

        <p v-if="!departments.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">No departments yet.</p>
        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="d in departments" :key="d.id" class="grid content-start gap-2 min-w-0 rounded-2xl border bg-card p-5" :data-testid="`department-${d.name}`">
                <div class="flex items-start justify-between gap-2"><h2 class="font-heading text-lg font-semibold"><Link :href="`/employees/departments/${d.id}`" class="hover:underline" data-testid="department-link">{{ d.name }}</Link></h2><StatusPill :status="d.is_active ? 'active' : 'inactive'" /></div>
                <p class="text-sm text-muted-foreground">{{ d.division ?? 'No division' }} · Managed by <Link v-if="d.manager_id" :href="`/employees/${d.manager_id}`" class="underline">{{ d.manager }}</Link><template v-else>no one yet</template></p>
                <p class="text-sm">{{ d.responsibilities ?? 'No description yet.' }}</p>
                <div class="mt-1 flex items-center justify-between text-sm"><span><b class="tabular-nums">{{ d.head }}</b> employees · <b class="tabular-nums">{{ d.open_positions }}</b> open</span></div>
            </article>
        </div>

    </div>
</template>
