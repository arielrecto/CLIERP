<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Warehouse = { id: number; code: string; name: string; address: string | null; is_default: boolean; is_active: boolean; items: number; value: string };
defineProps<{ warehouses: Warehouse[] }>();
const { can } = usePermissions();

const { open, editing, form, openForm, submit } = useFormDialog<Warehouse, Record<string, any>>(
    { create: '/inventory/warehouses', update: (w) => `/inventory/warehouses/${w.id}` },
    (w) => ({ code: w?.code ?? '', name: w?.name ?? '', address: w?.address ?? '', is_default: w?.is_default ?? false, is_active: w?.is_active ?? true }),
);
</script>

<template>
    <Head title="Warehouses" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Warehouses" description="Where stock is kept. The code is fixed once created because the stock ledger refers to it.">
            <Button v-if="can('inventory.warehouses.configure')" data-testid="new-warehouse" @click="openForm(null)"><Plus /> New warehouse</Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Code</th><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Address</th><th class="p-3 text-right font-medium">Items</th><th class="p-3 text-right font-medium">Stock value</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="w in warehouses" :key="w.id" class="border-b last:border-0" :data-testid="`warehouse-${w.code}`">
                        <td class="p-3 font-mono">{{ w.code }}</td>
                        <td class="p-3 font-medium">{{ w.name }}<span v-if="w.is_default" class="ml-2 rounded-full bg-accent px-2 py-0.5 text-xs font-normal">Default</span></td>
                        <td class="p-3">{{ w.address ?? '—' }}</td><td class="p-3 text-right tabular-nums">{{ w.items }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(w.value)) }}</td>
                        <td class="p-3"><StatusPill :status="w.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('inventory.warehouses.configure')" variant="outline" size="sm" @click="openForm(w)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader><DialogTitle>{{ editing ? 'Edit warehouse' : 'New warehouse' }}</DialogTitle><DialogDescription>A warehouse holding stock cannot be deactivated, and the default one cannot be deactivated either.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Code" for="w-code" :error="form.errors.code"><Input id="w-code" v-model="form.code" :disabled="!!editing" required /></FormField>
                    <FormField label="Name" for="w-name" :error="form.errors.name"><Input id="w-name" v-model="form.name" required /></FormField>
                    <FormField label="Address" for="w-addr" :error="form.errors.address"><Input id="w-addr" v-model="form.address" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_default" type="checkbox" class="size-4 accent-primary"> Default warehouse</label>
                    <template v-if="editing"><label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label><p v-if="form.errors.is_active" class="text-sm text-red-600" role="alert">{{ form.errors.is_active }}</p></template>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-warehouse">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
