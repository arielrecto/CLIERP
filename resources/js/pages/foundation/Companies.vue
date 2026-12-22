<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Building2, Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';
import type { CompanyRow } from '@/types';

const props = defineProps<{ companies: CompanyRow[]; taxClasses: string[]; costingMethods: string[]; canCreate: boolean }>();
const { can } = usePermissions();

const open = ref(false);
const editing = ref<CompanyRow | null>(null);

const form = useForm({
    name: '', legal_name: '', tin: '', tax_class: 'vat', currency: 'PHP', timezone: 'Asia/Manila',
    status: 'active', costing: 'weighted_average', invoice_prefix: 'SI', coa_version: '',
});

function openForm(company: CompanyRow | null) {
    editing.value = company;
    form.clearErrors();
    form.defaults({
        name: company?.name ?? '', legal_name: company?.legal_name ?? '', tin: company?.tin ?? '',
        tax_class: company?.tax_class ?? 'vat', currency: company?.currency ?? 'PHP', timezone: company?.timezone ?? 'Asia/Manila',
        status: company?.status ?? 'active', costing: company?.costing ?? 'weighted_average',
        invoice_prefix: company?.invoice_prefix ?? 'SI', coa_version: company?.coa_version ?? '',
    }).reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(`/foundation/companies/${editing.value.id}`, options) : form.post('/foundation/companies', options);
}

const opts = (values: string[]) => values.map((v) => ({ value: v, label: label(v) }));
</script>

<template>
    <Head title="Company" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Company" description="Legal entities, tax class and inventory costing. One installation can serve several companies.">
            <Button v-if="canCreate" data-testid="new-company" @click="openForm(null)"><Plus /> New company</Button>
        </PageHeader>

        <p v-if="!companies.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
            No company yet. Create the first one to start using CLIERP.
        </p>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="c in companies" :key="c.id" class="grid gap-3 rounded-2xl border bg-card p-5" :data-testid="`company-${c.id}`">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent"><Building2 class="size-5" /></span>
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-semibold">{{ c.name }}</h2>
                            <p class="truncate text-sm text-muted-foreground">{{ c.legal_name || '—' }}</p>
                        </div>
                    </div>
                    <StatusPill :status="c.status" />
                </div>
                <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                    <dt class="text-muted-foreground">TIN</dt><dd>{{ c.tin || '—' }}</dd>
                    <dt class="text-muted-foreground">Tax class</dt><dd>{{ label(c.tax_class) }}</dd>
                    <dt class="text-muted-foreground">Currency</dt><dd>{{ c.currency }}</dd>
                    <dt class="text-muted-foreground">Costing</dt><dd>{{ label(c.costing) }}</dd>
                    <dt class="text-muted-foreground">Time zone</dt><dd>{{ c.timezone }}</dd>
                </dl>
                <div class="flex items-center justify-between">
                    <span v-if="c.is_current" class="text-xs font-medium text-primary">Working in this company</span><span v-else />
                    <Button v-if="can('foundation.companies.configure')" variant="outline" size="sm" @click="openForm(c)">Edit</Button>
                </div>
            </article>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit company' : 'New company' }}</DialogTitle>
                    <DialogDescription>Default roles and this year's twelve fiscal periods are created for a new company.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Name" for="c-name" :error="form.errors.name" class="sm:col-span-2">
                        <Input id="c-name" v-model="form.name" required />
                    </FormField>
                    <FormField label="Legal name" for="c-legal" :error="form.errors.legal_name" class="sm:col-span-2">
                        <Input id="c-legal" v-model="form.legal_name" />
                    </FormField>
                    <FormField label="TIN" for="c-tin" :error="form.errors.tin">
                        <Input id="c-tin" v-model="form.tin" placeholder="000-000-000-000" />
                    </FormField>
                    <FormField label="Tax class" for="c-tax" :error="form.errors.tax_class">
                        <NativeSelect id="c-tax" v-model="form.tax_class" :options="opts(props.taxClasses)" />
                    </FormField>
                    <FormField label="Currency" for="c-cur" :error="form.errors.currency">
                        <Input id="c-cur" v-model="form.currency" maxlength="3" />
                    </FormField>
                    <FormField label="Time zone" for="c-tz" :error="form.errors.timezone">
                        <Input id="c-tz" v-model="form.timezone" />
                    </FormField>
                    <FormField label="Inventory costing" for="c-cost" :error="form.errors.costing">
                        <NativeSelect id="c-cost" v-model="form.costing" :options="opts(props.costingMethods)" />
                    </FormField>
                    <FormField label="Invoice prefix" for="c-pre" :error="form.errors.invoice_prefix">
                        <Input id="c-pre" v-model="form.invoice_prefix" />
                    </FormField>
                    <FormField label="Chart of accounts version" for="c-coa" :error="form.errors.coa_version">
                        <Input id="c-coa" v-model="form.coa_version" />
                    </FormField>
                    <FormField label="Status" for="c-status" :error="form.errors.status">
                        <NativeSelect id="c-status" v-model="form.status" :options="opts(['active', 'inactive'])" />
                    </FormField>
                    <DialogFooter class="sm:col-span-2">
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing" data-testid="save-company">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
