<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import ViewToggle from '@/components/foundation/ViewToggle.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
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

const blankAddresses = () => Object.fromEntries(props.addressTypes.map((t) => [t, { line1: '', city: '', province: '', postal_code: '' }]));

const { open, editing, form, openForm, submit } = useFormDialog<Contact, Record<string, any>>(
    { create: '/contacts', update: (c) => `/contacts/${c.id}` },
    (c) => {
        const addresses = blankAddresses();
        c?.addresses.forEach((a) => (addresses[a.type] = { line1: a.line1, city: a.city ?? '', province: a.province ?? '', postal_code: a.postal_code ?? '' }));
        return {
            name: c?.name ?? '', kind: c?.kind ?? 'company', parent_id: c?.parent_id ?? '', email: c?.email ?? '', phone: c?.phone ?? '', tin: c?.tin ?? '',
            is_customer: c?.is_customer ?? false, is_vendor: c?.is_vendor ?? false, is_member: c?.is_member ?? false,
            payment_term_id: c?.payment_term_id ?? '', payment_method_id: c?.payment_method_id ?? '', credit_limit: c?.credit_limit ?? 0,
            withholding_atc: c?.withholding_atc ?? '', is_active: c?.is_active ?? true, addresses,
        };
    },
);
// Only addresses with a street line are sent; the rest are blank rows the user left alone.
form.transform((d) => ({
    ...d,
    addresses: Object.entries(d.addresses as Record<string, Address>).filter(([, a]) => a.line1.trim() !== '').map(([type, a]) => ({ ...a, type })),
}));

const options = (list: Option[], none: string) => [{ value: '', label: none }, ...list.map((o) => ({ value: o.id, label: o.name }))];
const roles = (c: Contact) => [c.is_customer && 'Customer', c.is_vendor && 'Vendor', c.is_member && 'Member', c.employee && 'Employee'].filter(Boolean).join(', ') || 'Contact';
</script>

<template>
    <Head title="Contacts" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Contacts" description="One address book for customers, vendors and members. A contact can hold several roles, and people can belong to a company.">
            <ViewToggle v-model="mode" />
            <Button v-if="can('contacts.contacts.create')" data-testid="new-contact" @click="openForm(null)"><Plus /> New contact</Button>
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
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Roles</th><th class="p-3 font-medium">Terms</th><th class="p-3 font-medium">Address</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="c in contacts.data" :key="c.id" class="border-b last:border-0" data-testid="contact-row">
                        <td class="p-3"><div class="font-medium">{{ c.name }}</div><div class="text-muted-foreground">{{ c.parent ? `at ${c.parent}` : c.email }}</div></td>
                        <td class="p-3">{{ roles(c) }}<Link v-if="c.employee" :href="`/employees/${c.employee.id}`" class="ml-1 underline" :data-testid="`employee-link-${c.name}`">{{ c.employee.code }}</Link></td><td class="p-3">{{ c.payment_term ?? '—' }}</td>
                        <td class="p-3">{{ c.address_summary ?? '—' }}<span v-if="c.address_inherited" class="text-xs text-muted-foreground"> (company address)</span></td>
                        <td class="p-3"><StatusPill :status="c.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('contacts.contacts.configure')" variant="outline" size="sm" @click="openForm(c)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="c in contacts.data" :key="c.id" class="grid gap-2 rounded-2xl border bg-card p-5" data-testid="contact-row">
                <div class="flex items-start justify-between gap-2"><h2 class="font-semibold">{{ c.name }}</h2><StatusPill :status="c.is_active ? 'active' : 'inactive'" /></div>
                <p class="text-sm text-muted-foreground">{{ roles(c) }}<template v-if="c.parent"> · at {{ c.parent }}</template><Link v-if="c.employee" :href="`/employees/${c.employee.id}`" class="ml-1 underline">{{ c.employee.code }}</Link></p>
                <p class="text-sm">{{ c.email ?? c.phone ?? '—' }}</p>
                <p class="text-sm text-muted-foreground">{{ c.address_summary ?? 'No address' }}</p>
                <div v-if="can('contacts.contacts.configure')" class="mt-1"><Button variant="outline" size="sm" @click="openForm(c)">Edit</Button></div>
            </article>
        </div>

        <Pagination :page="contacts" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit contact' : 'New contact' }}</DialogTitle>
                    <DialogDescription>Terms, method and credit set here fill in on new quotations and RFQs. Changing a document later does not change the contact.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Name" for="k-name" :error="form.errors.name" class="sm:col-span-2"><Input id="k-name" v-model="form.name" required /></FormField>
                    <FormField label="Type" for="k-kind" :error="form.errors.kind"><NativeSelect id="k-kind" v-model="form.kind" :options="[{ value: 'company', label: 'Company' }, { value: 'person', label: 'Person' }]" /></FormField>
                    <FormField v-if="form.kind === 'person'" label="Works at" for="k-parent" :error="form.errors.parent_id"><NativeSelect id="k-parent" v-model="form.parent_id" :options="options(parents.filter((p) => p.id !== editing?.id), 'No company')" /></FormField>
                    <FormField label="Email" for="k-email" :error="form.errors.email"><Input id="k-email" v-model="form.email" type="email" /></FormField>
                    <FormField label="Phone" for="k-phone" :error="form.errors.phone"><Input id="k-phone" v-model="form.phone" /></FormField>
                    <FormField label="TIN" for="k-tin" :error="form.errors.tin"><Input id="k-tin" v-model="form.tin" placeholder="000-000-000-000" /></FormField>
                    <FormField label="Withholding ATC" for="k-atc" :error="form.errors.withholding_atc"><Input id="k-atc" v-model="form.withholding_atc" placeholder="e.g. WC010" /></FormField>

                    <fieldset class="flex flex-wrap gap-4 sm:col-span-2"><legend class="mb-1 text-sm font-medium">Roles</legend>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_customer" type="checkbox" class="size-4 accent-primary" data-testid="role-customer"> Customer</label>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_vendor" type="checkbox" class="size-4 accent-primary" data-testid="role-vendor"> Vendor</label>
                        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_member" type="checkbox" class="size-4 accent-primary"> Member</label>
                    </fieldset>

                    <FormField label="Default payment terms" for="k-term" :error="form.errors.payment_term_id"><NativeSelect id="k-term" v-model="form.payment_term_id" :options="options(terms, 'None')" /></FormField>
                    <FormField label="Default payment method" for="k-method" :error="form.errors.payment_method_id"><NativeSelect id="k-method" v-model="form.payment_method_id" :options="options(methods, 'None')" /></FormField>
                    <FormField v-if="form.is_customer" label="Credit limit (₱)" for="k-credit" :error="form.errors.credit_limit"><Input id="k-credit" v-model="form.credit_limit" type="number" min="0" step="0.01" /></FormField>

                    <fieldset v-for="t in addressTypes" :key="t" class="grid gap-2 rounded-xl border p-3 sm:col-span-2">
                        <legend class="px-1 text-sm font-semibold">{{ label(t) }} address</legend>
                        <Input v-model="form.addresses[t].line1" :aria-label="`${label(t)} address line`" placeholder="Street, building" :data-testid="`addr-${t}`" />
                        <div class="grid grid-cols-3 gap-2">
                            <Input v-model="form.addresses[t].city" :aria-label="`${label(t)} city`" placeholder="City" />
                            <Input v-model="form.addresses[t].province" :aria-label="`${label(t)} province`" placeholder="Province" />
                            <Input v-model="form.addresses[t].postal_code" :aria-label="`${label(t)} postal code`" placeholder="Postal code" />
                        </div>
                    </fieldset>
                    <p v-if="form.kind === 'person'" class="text-xs text-muted-foreground sm:col-span-2">A person with no address uses the company's.</p>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-contact">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
