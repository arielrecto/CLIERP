<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
import { usePermissions } from '@/composables/usePermissions';

type Method = { id: number; name: string; direction: string; account_code: string | null; is_active: boolean };

defineProps<{ methods: Method[]; directions: string[] }>();
const { can } = usePermissions();

const { open, editing, form, openForm, submit } = useFormDialog<Method, Record<string, any>>(
    { create: '/foundation/payment-methods', update: (m) => `/foundation/payment-methods/${m.id}` },
    (m) => ({ name: m?.name ?? '', direction: m?.direction ?? 'both', account_code: m?.account_code ?? '', is_active: m?.is_active ?? true }),
);

const directionLabel = (d: string) => (d === 'both' ? 'Receiving and paying' : 'Receiving only');
</script>

<template>
    <Head title="Payment methods" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Payment methods" description="How money moves. Each method posts to one ledger account and is for receiving only, or for both receiving and paying.">
            <Button v-if="can('foundation.payments.configure')" data-testid="new-method" @click="openForm(null)"><Plus /> New method</Button>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[520px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Used for</th><th class="p-3 font-medium">Posts to account</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="m in methods" :key="m.id" class="border-b last:border-0" :data-testid="`method-${m.id}`">
                        <td class="p-3 font-medium">{{ m.name }}</td><td class="p-3">{{ directionLabel(m.direction) }}</td>
                        <td class="p-3 font-mono">{{ m.account_code ?? '—' }}</td>
                        <td class="p-3"><StatusPill :status="m.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('foundation.payments.configure')" variant="outline" size="sm" @click="openForm(m)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit payment method' : 'New payment method' }}</DialogTitle>
                    <DialogDescription>The account code is optional until Accounting is in use.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Name" for="m-name" :error="form.errors.name"><Input id="m-name" v-model="form.name" required /></FormField>
                    <FormField label="Used for" for="m-dir" :error="form.errors.direction"><NativeSelect id="m-dir" v-model="form.direction" :options="directions.map((v) => ({ value: v, label: directionLabel(v) }))" /></FormField>
                    <FormField label="Ledger account code" for="m-acct" :error="form.errors.account_code"><Input id="m-acct" v-model="form.account_code" placeholder="e.g. 11130" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-method">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
