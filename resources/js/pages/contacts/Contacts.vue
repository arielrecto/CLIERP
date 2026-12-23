<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import ViewToggle from '@/components/foundation/ViewToggle.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { useViewMode } from '@/composables/useViewMode';
import { label } from '@/lib/format';
import type { Paginated } from '@/types';

type Address = { type: string; line1: string; city: string | null; province: string | null; postal_code: string | null };
type Contact = {
    employee: { id: number; code: string; name: string } | null;
    id: number; name: string; kind: string; parent_id: number | null; parent: string | null; email: string | null; phone: string | null; tin: string | null;
    is_customer: boolean; is_vendor: boolean; is_member: boolean; payment_term_id: number | null; payment_method_id: number | null;
    payment_term: string | null; payment_method: string | null; credit_limit: number; withholding_atc: string | null; is_active: boolean;
    addresses: Address[]; address_summary: string | null; address_inherited: boolean;
};
type Option = { id: number; name: string };

const props = defineProps<{
    filters: { q: string; role: string | null };
    contacts: Paginated<Contact>;
    terms: Option[]; methods: Option[]; parents: Option[]; addressTypes: string[];
}>();
const { can } = usePermissions();
const mode = useViewMode('contacts');
const search = ref(props.filters.q);
const role = ref(props.filters.role ?? '');
const run = () => router.get('/contacts', { q: search.value || undefined, role: role.value || undefined }, { preserveState: true, replace: true });

const roles = (c: Contact) => [c.is_customer && 'Customer', c.is_vendor && 'Vendor', c.is_member && 'Member', c.employee && 'Employee'].filter(Boolean).join(', ') || 'Contact';
</script>

<template>
    <Head title="Contacts" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Contacts" description="One address book for customers, vendors and members. A contact can hold several roles, and people can belong to a company.">
            <ViewToggle v-model="mode" />
            <Button v-if="can('contacts.contacts.create')" as-child><Link href="/contacts/create" data-testid="new-contact"><Plus /> New contact</Link></Button>
        </PageHeader>

        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <input v-model="search" type="search" aria-label="Search contacts" placeholder="Search name, email or TIN…" class="h-9 w-64 rounded-md border bg-card px-3 text-sm">
            <select v-model="role" aria-label="Filter by role" class="h-9 rounded-md border bg-card px-3 text-sm" @change="run">
                <option value="">All roles</option><option value="customer">Customers</option><option value="vendor">Vendors</option><option value="member">Members</option>
            </select>
        </form>

        <p v-if="!contacts.data.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">No contacts found.</p>

        <div v-else-if="mode === 'table'" class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Roles</th><th class="p-3 font-medium">Terms</th><th class="p-3 font-medium">Address</th><th class="p-3 font-medium">Status</th></tr></thead>
                <tbody>
                    <tr v-for="c in contacts.data" :key="c.id" class="border-b last:border-0" data-testid="contact-row">
                        <td class="p-3"><Link :href="`/contacts/${c.id}`" class="font-medium hover:underline" data-testid="contact-link">{{ c.name }}</Link><div class="text-muted-foreground">{{ c.parent ? `at ${c.parent}` : c.email }}</div></td>
                        <td class="p-3">{{ roles(c) }}<Link v-if="c.employee" :href="`/employees/${c.employee.id}`" class="ml-1 underline" :data-testid="`employee-link-${c.name}`">{{ c.employee.code }}</Link></td><td class="p-3">{{ c.payment_term ?? '—' }}</td>
                        <td class="p-3">{{ c.address_summary ?? '—' }}<span v-if="c.address_inherited" class="text-xs text-muted-foreground"> (company address)</span></td>
                        <td class="p-3"><StatusPill :status="c.is_active ? 'active' : 'inactive'" /></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="c in contacts.data" :key="c.id" class="grid gap-2 min-w-0 rounded-2xl border bg-card p-5" data-testid="contact-row">
                <div class="flex items-start justify-between gap-2"><h2 class="font-semibold"><Link :href="`/contacts/${c.id}`" class="hover:underline" data-testid="contact-link">{{ c.name }}</Link></h2><StatusPill :status="c.is_active ? 'active' : 'inactive'" /></div>
                <p class="text-sm text-muted-foreground">{{ roles(c) }}<template v-if="c.parent"> · at {{ c.parent }}</template><Link v-if="c.employee" :href="`/employees/${c.employee.id}`" class="ml-1 underline">{{ c.employee.code }}</Link></p>
                <p class="text-sm">{{ c.email ?? c.phone ?? '—' }}</p>
                <p class="text-sm text-muted-foreground">{{ c.address_summary ?? 'No address' }}</p>
            </article>
        </div>

        <Pagination :page="contacts" />
    </div>
</template>
