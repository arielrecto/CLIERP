<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { label } from '@/lib/format';
import type { RoleRow } from '@/types';

defineProps<{ roles: RoleRow[]; permissionGroups: Record<string, string[]> }>();
const { can } = usePermissions();

const open = ref(false);
const editing = ref<RoleRow | null>(null);
const form = useForm({ name: '', permissions: [] as string[] });

function openForm(role: RoleRow | null) {
    editing.value = role;
    form.clearErrors();
    form.defaults({ name: role?.name ?? '', permissions: [...(role?.permissions ?? [])] }).reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(`/foundation/roles/${editing.value.id}`, options) : form.post('/foundation/roles', options);
}

function remove(role: RoleRow) {
    if (confirm(`Delete the role "${role.name}"?`)) {
        router.delete(`/foundation/roles/${role.id}`, { preserveScroll: true });
    }
}

const summary = (r: RoleRow) => (r.permissions.includes('*') ? 'Full access' : `${r.permissions.length} permission${r.permissions.length === 1 ? '' : 's'}`);
const pretty = (p: string) => p.split('.').slice(1).map(label).join(' · ');
</script>

<template>
    <Head title="Roles" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Roles" description="Each role lists what its holders may do in this company. Users can hold several roles.">
            <Button v-if="can('foundation.roles.configure')" data-testid="new-role" @click="openForm(null)"><Plus /> New role</Button>
        </PageHeader>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="r in roles" :key="r.id" class="grid gap-2 min-w-0 rounded-2xl border bg-card p-5" :data-testid="`role-card-${r.name}`">
                <h2 class="text-lg font-semibold">{{ r.name }}</h2>
                <p class="text-sm text-muted-foreground">{{ summary(r) }} · {{ r.users_count }} user{{ r.users_count === 1 ? '' : 's' }}</p>
                <div v-if="can('foundation.roles.configure')" class="mt-2 flex gap-2">
                    <Button variant="outline" size="sm" @click="openForm(r)">Edit</Button>
                    <Button variant="ghost" size="sm" :disabled="r.users_count > 0" @click="remove(r)">Delete</Button>
                </div>
            </article>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit role' : 'New role' }}</DialogTitle>
                    <DialogDescription>Tick what this role may do. Full access overrides the list.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Name" for="r-name" :error="form.errors.name"><Input id="r-name" v-model="form.name" required /></FormField>
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input v-model="form.permissions" type="checkbox" value="*" class="size-4 accent-primary" data-testid="perm-all"> Full access
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input v-model="form.permissions" type="checkbox" value="*.view" class="size-4 accent-primary" :disabled="form.permissions.includes('*')" data-testid="perm-readonly"> View everything (read-only)
                    </label>
                    <fieldset v-for="(perms, group) in permissionGroups" :key="group" class="grid gap-1 rounded-xl border p-3" :disabled="form.permissions.includes('*')">
                        <legend class="px-1 text-sm font-semibold">{{ label(String(group)) }}</legend>
                        <label v-for="p in perms" :key="p" class="flex items-center gap-2 text-sm">
                            <input v-model="form.permissions" type="checkbox" :value="p" class="size-4 accent-primary"> {{ pretty(p) }}
                        </label>
                    </fieldset>
                    <p v-if="form.errors.permissions" class="text-sm text-red-600">{{ form.errors.permissions }}</p>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing" data-testid="save-role">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
