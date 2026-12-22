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
import { label } from '@/lib/format';

type Term = { id: number; name: string; type: string; days: number; discount_percent: number; discount_days: number; down_payment_percent: number; is_active: boolean };

defineProps<{ terms: Term[]; types: string[] }>();
const { can } = usePermissions();

const { open, editing, form, openForm, submit } = useFormDialog<Term, Record<string, any>>(
    { create: '/foundation/payment-terms', update: (t) => `/foundation/payment-terms/${t.id}` },
    (t) => ({
        name: t?.name ?? '', type: t?.type ?? 'net', days: t?.days ?? 30, discount_percent: t?.discount_percent ?? 0,
        discount_days: t?.discount_days ?? 0, down_payment_percent: t?.down_payment_percent ?? 0, is_active: t?.is_active ?? true,
    }),
);

const detail = (t: Term) =>
    t.type === 'net'
        ? `Due in ${t.days} days${t.discount_percent ? `, ${t.discount_percent}% off if paid within ${t.discount_days} days` : ''}`
        : t.type === 'down_payment'
          ? `${t.down_payment_percent}% paid up front`
          : 'Due at once';
</script>

<template>
    <Head title="Payment terms" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Payment terms" description="When a customer or vendor must pay. Contacts and documents pick from this list.">
            <Button v-if="can('foundation.payments.configure')" data-testid="new-term" @click="openForm(null)"><Plus /> New term</Button>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[560px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Type</th><th class="p-3 font-medium">Terms</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="t in terms" :key="t.id" class="border-b last:border-0" :data-testid="`term-${t.id}`">
                        <td class="p-3 font-medium">{{ t.name }}</td><td class="p-3">{{ label(t.type) }}</td><td class="p-3">{{ detail(t) }}</td>
                        <td class="p-3"><StatusPill :status="t.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('foundation.payments.configure')" variant="outline" size="sm" @click="openForm(t)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit payment term' : 'New payment term' }}</DialogTitle>
                    <DialogDescription>Terms are switched off, not deleted, once documents use them.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Name" for="t-name" :error="form.errors.name"><Input id="t-name" v-model="form.name" required /></FormField>
                    <FormField label="Type" for="t-type" :error="form.errors.type"><NativeSelect id="t-type" v-model="form.type" :options="types.map((v) => ({ value: v, label: label(v) }))" /></FormField>
                    <template v-if="form.type === 'net'">
                        <FormField label="Days until due" for="t-days" :error="form.errors.days"><Input id="t-days" v-model="form.days" type="number" min="1" /></FormField>
                        <div class="grid grid-cols-2 gap-3">
                            <FormField label="Early-pay discount %" for="t-disc" :error="form.errors.discount_percent"><Input id="t-disc" v-model="form.discount_percent" type="number" min="0" max="100" step="0.01" /></FormField>
                            <FormField label="…if paid within (days)" for="t-discdays" :error="form.errors.discount_days"><Input id="t-discdays" v-model="form.discount_days" type="number" min="0" /></FormField>
                        </div>
                    </template>
                    <FormField v-if="form.type === 'down_payment'" label="Down payment %" for="t-down" :error="form.errors.down_payment_percent"><Input id="t-down" v-model="form.down_payment_percent" type="number" min="1" max="99" step="0.01" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-term">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
