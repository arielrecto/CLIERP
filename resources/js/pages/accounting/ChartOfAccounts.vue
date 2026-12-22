<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';

type Account = { id: number; code: string; name: string; class: number; normal_balance: string; is_active: boolean };

const props = defineProps<{ coaVersion: string | null; classes: { number: number; name: string }[]; accounts: Account[] }>();
const { can } = usePermissions();

const grouped = computed(() => props.classes.map((c) => ({ ...c, rows: props.accounts.filter((a) => a.class === c.number) })));
const unconfirmed = computed(() => (props.coaVersion ?? '').includes('unconfirmed'));

const { open, editing, form, openForm, submit } = useFormDialog<Account, Record<string, any>>(
    { create: '/accounting/accounts', update: (a) => `/accounting/accounts/${a.id}` },
    (a) => ({ code: a?.code ?? '', name: a?.name ?? '', normal_balance: a?.normal_balance ?? '', is_active: a?.is_active ?? true }),
);
const balanceOptions = [{ value: '', label: 'Default for the class' }, { value: 'debit', label: 'Debit' }, { value: 'credit', label: 'Credit' }];
</script>

<template>
    <Head title="Chart of accounts" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Chart of accounts" description="Account codes are five digits. The first digit is the class: 1 assets, 2 liabilities, 3 equity, 4 revenue, 5 cost of goods sold, 7 expenses.">
            <Button v-if="can('accounting.accounts.configure')" data-testid="new-account" @click="openForm(null)"><Plus /> New account</Button>
        </PageHeader>

        <p v-if="unconfirmed" role="note" class="flex items-start gap-2 rounded-xl bg-accent p-3 text-sm" data-testid="coa-warning">
            <TriangleAlert class="mt-0.5 size-4 shrink-0" />
            <span>This is a minimal starter chart, not the official CDA chart. The CDA circular it was drafted from may have been repealed, so confirm the current chart with your CPA before real transactions are posted.</span>
        </p>

        <section v-for="g in grouped" :key="g.number" class="grid gap-2">
            <h2 class="text-lg font-semibold">{{ g.number }} · {{ g.name }}</h2>
            <p v-if="!g.rows.length" class="text-sm text-muted-foreground">No accounts yet.</p>
            <div v-else class="overflow-x-auto rounded-2xl border bg-card">
                <table class="w-full min-w-[480px] text-sm">
                    <tbody>
                        <tr v-for="a in g.rows" :key="a.id" class="border-b last:border-0" :data-testid="`account-${a.code}`">
                            <td class="w-24 p-3 font-mono">{{ a.code }}</td><td class="p-3 font-medium">{{ a.name }}</td><td class="p-3">{{ label(a.normal_balance) }}</td>
                            <td class="p-3"><StatusPill :status="a.is_active ? 'active' : 'inactive'" /></td>
                            <td class="p-3 text-right"><Button v-if="can('accounting.accounts.configure')" variant="outline" size="sm" @click="openForm(a)">Edit</Button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ editing ? `Edit account ${editing.code}` : 'New account' }}</DialogTitle>
                    <DialogDescription>{{ editing ? 'The code cannot change because ledgers will point at it.' : 'Pick a code that starts with the right class digit.' }}</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField v-if="!editing" label="Code" for="a-code" :error="form.errors.code"><Input id="a-code" v-model="form.code" maxlength="5" inputmode="numeric" required /></FormField>
                    <FormField label="Name" for="a-name" :error="form.errors.name"><Input id="a-name" v-model="form.name" required /></FormField>
                    <FormField label="Normal balance" for="a-bal" :error="form.errors.normal_balance"><NativeSelect id="a-bal" v-model="form.normal_balance" :options="editing ? balanceOptions.slice(1) : balanceOptions" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-account">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
