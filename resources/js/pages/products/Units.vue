<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
import { usePermissions } from '@/composables/usePermissions';

type Unit = { id: number; name: string; abbreviation: string; in_use: boolean };

defineProps<{ units: Unit[] }>();
const { can } = usePermissions();

const { open, editing, form, openForm, submit } = useFormDialog<Unit, Record<string, any>>(
    { create: '/products/units', update: (u) => `/products/units/${u.id}` },
    (u) => ({ name: u?.name ?? '', abbreviation: u?.abbreviation ?? '' }),
);
</script>

<template>
    <Head title="Units" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Units" description="Units of measure used by products. A unit that products use stays on the list.">
            <Button v-if="can('products.units.configure')" data-testid="new-unit" @click="openForm(null)"><Plus /> New unit</Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[420px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Abbreviation</th><th class="p-3 font-medium">In use</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="u in units" :key="u.id" class="border-b last:border-0" :data-testid="`unit-${u.abbreviation}`">
                        <td class="p-3 font-medium">{{ u.name }}</td><td class="p-3 font-mono">{{ u.abbreviation }}</td><td class="p-3">{{ u.in_use ? 'Yes' : 'No' }}</td>
                        <td class="p-3 text-right"><Button v-if="can('products.units.configure')" variant="outline" size="sm" @click="openForm(u)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader><DialogTitle>{{ editing ? 'Edit unit' : 'New unit' }}</DialogTitle></DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Name" for="un-name" :error="form.errors.name"><Input id="un-name" v-model="form.name" required /></FormField>
                    <FormField label="Abbreviation" for="un-abbr" :error="form.errors.abbreviation"><Input id="un-abbr" v-model="form.abbreviation" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-unit">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
