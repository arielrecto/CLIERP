<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Mail, Phone, Tag, User } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { label } from '@/lib/format';

type Address = { type: string; line1: string; city: string | null; province: string | null; postal_code: string | null };
type Option = { id: number; name: string };
const props = defineProps<{
    contact: (Record<string, any> & { addresses: Address[]; people: { id: number; name: string; email: string | null; phone: string | null }[]; image: { id: number; url: string } | null; employee: { id: number; code: string; name: string } | null }) | null;
    terms: Option[]; methods: Option[]; parents: Option[]; addressTypes: string[];
}>();
const { can } = usePermissions();
// No contact yet means the blank sheet: Save creates it.
const isNew = computed(() => props.contact === null);
const BLANK = { id: 0, name: '', kind: 'company', parent_id: null, parent: null, email: null, phone: null, tin: null, withholding_atc: null, is_customer: false, is_vendor: false, is_member: false, is_active: true, payment_term_id: null, payment_method_id: null, credit_limit: 0, addresses: [], people: [], employee: null, address_inherited: false, image: null };
const c = computed(() => props.contact ?? BLANK);
const canEdit = computed(() => can(isNew.value ? 'contacts.contacts.create' : 'contacts.contacts.configure'));

const tabs = [{ key: 'details', label: 'Contacts & addresses' }, { key: 'sales', label: 'Sales & purchase' }, { key: 'accounting', label: 'Accounting' }];
const tab = ref('details');
const pick = (list: Option[], none: string) => [{ value: '', label: none }, ...list.map((o) => ({ value: String(o.id), label: o.name }))];

const fields = () => {
    const v = c.value;
    const addresses: Record<string, { line1: string; city: string; province: string; postal_code: string }> = {};
    for (const t of props.addressTypes) {
        const a = v.addresses.find((x) => x.type === t);
        addresses[t] = { line1: a?.line1 ?? '', city: a?.city ?? '', province: a?.province ?? '', postal_code: a?.postal_code ?? '' };
    }
    return {
        name: v.name, kind: v.kind, parent_id: v.parent_id ? String(v.parent_id) : '', email: v.email ?? '', phone: v.phone ?? '', tin: v.tin ?? '', withholding_atc: v.withholding_atc ?? '',
        is_customer: v.is_customer as boolean, is_vendor: v.is_vendor as boolean, is_member: v.is_member as boolean, is_active: v.is_active as boolean,
        payment_term_id: v.payment_term_id ? String(v.payment_term_id) : '', payment_method_id: v.payment_method_id ? String(v.payment_method_id) : '', credit_limit: String(v.credit_limit ?? 0), addresses,
    };
};
const form = useRecordForm(() => c.value.id, fields);
form.transform((d) => ({
    ...d, parent_id: d.parent_id || null, email: d.email || null, phone: d.phone || null, tin: d.tin || null, withholding_atc: d.withholding_atc || null,
    payment_term_id: d.payment_term_id || null, payment_method_id: d.payment_method_id || null, credit_limit: d.credit_limit || 0,
    addresses: Object.entries(d.addresses).filter(([, a]) => a.line1.trim() !== '').map(([type, a]) => ({ type, line1: a.line1, city: a.city || null, province: a.province || null, postal_code: a.postal_code || null })),
}));
const save = () => (isNew.value ? form.post('/contacts') : form.put(`/contacts/${c.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() }));
const discard = () => { if (isNew.value) { router.visit('/contacts'); return; } form.reset(); form.clearErrors(); };
const roles = computed(() => [c.value.is_customer && 'Customer', c.value.is_vendor && 'Vendor', c.value.is_member && 'Member', c.value.employee && 'Employee'].filter(Boolean).join(', ') || 'Contact');
const initials = computed(() => c.value.name.split(/[ ,.]+/).filter(Boolean).slice(0, 2).map((w: string) => w[0]).join('').toUpperCase() || '+');
</script>

<template>
    <Head :title="isNew ? 'New contact' : c.name" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'contact', id: c.id }" v-model:tab="tab" v-model:title="form.name" :editable="canEdit" :title-error="form.errors.name" :initials="initials" :image="c.image ?? null" :file-owner="isNew ? null : { type: 'contact', id: c.id }" :round="c.kind === 'person'" tone="sage" :tabs="tabs" :dirty="form.isDirty" :creating="isNew" title-placeholder="Contact name" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/contacts" class="underline">Contacts</Link><template v-if="c.parent"> / <Link :href="`/contacts/${c.parent_id}`" class="underline">{{ c.parent }}</Link></template> / {{ isNew ? 'New contact' : c.name }}</p></template>
            <template #lines>
                <RecordLine :icon="c.kind === 'company' ? Building2 : User">{{ label(c.kind) }}<template v-if="c.parent"> · {{ c.parent }}</template></RecordLine>
                <RecordLine v-if="c.email" :icon="Mail">{{ c.email }}</RecordLine>
                <RecordLine v-if="c.phone" :icon="Phone">{{ c.phone }}</RecordLine>
                <RecordLine :icon="Tag">{{ roles }}</RecordLine>
            </template>
            <template #status>
                <StatusPill v-if="!isNew" :status="c.is_active ? 'active' : 'inactive'" />
                <Link v-if="c.employee" :href="`/employees/${c.employee.id}`" class="text-sm underline" data-testid="employee-link">Employee {{ c.employee.code }}</Link>
            </template>

            <template v-if="tab === 'details'">
                <RecordSection title="Contact details">
                    <RecordField v-model="form.kind" label="Type" type="select" :options="[{ value: 'company', label: 'Company' }, { value: 'person', label: 'Person' }]" :readonly="!canEdit" :error="form.errors.kind" />
                    <RecordField v-if="form.kind === 'person'" v-model="form.parent_id" label="Works at" type="select" :options="pick(parents, 'No company')" :readonly="!canEdit" :error="form.errors.parent_id" />
                    <RecordField v-model="form.email" label="Email" type="email" :readonly="!canEdit" :error="form.errors.email" />
                    <RecordField v-model="form.phone" label="Phone" type="tel" :readonly="!canEdit" :error="form.errors.phone" />
                    <RecordField v-model="form.is_active" label="Active" type="checkbox" :readonly="!canEdit" />
                </RecordSection>
                <RecordSection title="Addresses">
                    <div v-for="t in addressTypes" :key="t" class="mb-3 rounded-2xl bg-secondary p-4">
                        <span class="rounded-full bg-[#f8ecd5] px-3 py-1 text-sm font-medium text-[#a87a2a] dark:bg-[#4a3b1f] dark:text-[#e2b56a]">{{ label(t) }} address</span>
                        <RecordField v-model="form.addresses[t].line1" label="Street, building" :readonly="!canEdit" :error="form.errors[`addresses.${t}.line1` as keyof typeof form.errors]" :testid="`addr-${t}`" />
                        <RecordField v-model="form.addresses[t].city" label="City" :readonly="!canEdit" />
                        <RecordField v-model="form.addresses[t].province" label="Province" :readonly="!canEdit" />
                        <RecordField v-model="form.addresses[t].postal_code" label="Postal code" :readonly="!canEdit" />
                    </div>
                    <p v-if="c.address_inherited" class="mt-2 text-xs text-muted-foreground">Shows the company address until you add one here.</p>
                </RecordSection>
                <RecordSection v-if="!isNew && c.people.length" :title="`People at ${c.name}`">
                    <ul class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3"><li v-for="p in c.people" :key="p.id"><Link :href="`/contacts/${p.id}`" class="block rounded-xl border px-4 py-2 hover:bg-accent/40"><b>{{ p.name }}</b><small class="block text-muted-foreground">{{ p.email ?? p.phone ?? '—' }}</small></Link></li></ul>
                </RecordSection>
            </template>

            <template v-else-if="tab === 'sales'">
                <RecordSection title="Roles">
                    <RecordField v-model="form.is_customer" label="Customer" type="checkbox" :readonly="!canEdit" testid="role-customer" />
                    <RecordField v-model="form.is_vendor" label="Vendor" type="checkbox" :readonly="!canEdit" testid="role-vendor" />
                    <RecordField v-model="form.is_member" label="Member" type="checkbox" :readonly="!canEdit" />
                    <RecordField :model-value="c.employee ? `${c.employee.name} (${c.employee.code})` : ''" label="Employee" readonly hint="Set on the employee's profile." />
                </RecordSection>
                <RecordSection title="Defaults for new documents">
                    <RecordField v-model="form.payment_term_id" label="Payment terms" type="select" :options="pick(terms, 'None')" :readonly="!canEdit" :error="form.errors.payment_term_id" />
                    <RecordField v-model="form.payment_method_id" label="Payment method" type="select" :options="pick(methods, 'None')" :readonly="!canEdit" :error="form.errors.payment_method_id" />
                    <RecordField v-if="form.is_customer" v-model="form.credit_limit" label="Credit limit (₱)" type="number" step="0.01" :readonly="!canEdit" :error="form.errors.credit_limit" testid="f-credit" />
                    <p class="mt-2 text-xs text-muted-foreground">These fill in on new quotations, orders, RFQs and bills. Changing a document later does not change the contact.</p>
                </RecordSection>
            </template>

            <RecordSection v-else title="Tax">
                <RecordField v-model="form.tin" label="TIN" placeholder="000-000-000-000" :readonly="!canEdit" :error="form.errors.tin" testid="f-tin" />
                <RecordField v-model="form.withholding_atc" label="Withholding ATC" placeholder="e.g. WC158" :readonly="!canEdit" :error="form.errors.withholding_atc" />
            </RecordSection>
        </RecordSheet>
    </div>
</template>
