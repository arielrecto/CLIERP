<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import type { UserRow } from '@/types';

defineProps<{ users: UserRow[]; roles: { id: number; name: string }[] }>();
const { can } = usePermissions();

const open = ref(false);
const editing = ref<UserRow | null>(null);
const form = useForm({ name: '', email: '', password: '', is_active: true, role_ids: [] as number[] });

function openForm(user: UserRow | null) {
    editing.value = user;
    form.clearErrors();
    form.defaults({ name: user?.name ?? '', email: user?.email ?? '', password: '', is_active: user?.is_active ?? true, role_ids: [...(user?.role_ids ?? [])] }).reset();
    open.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(`/foundation/users/${editing.value.id}`, options) : form.post('/foundation/users', options);
}
</script>

<template>
    <Head title="Users" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Users" description="Accounts with access to this company. Accounts are deactivated, never deleted, so history stays attributable.">
            <Button v-if="can('foundation.users.create')" data-testid="new-user" @click="openForm(null)"><Plus /> New user</Button>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="border-b text-left text-muted-foreground">
                    <tr><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Roles</th><th class="p-3 font-medium">2FA</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr>
                </thead>
                <tbody>
                    <tr v-for="u in users" :key="u.id" class="border-b last:border-0" :data-testid="`user-${u.id}`">
                        <td class="p-3"><div class="font-medium">{{ u.name }}</div><div class="text-muted-foreground">{{ u.email }}</div></td>
                        <td class="p-3">{{ u.roles.join(', ') || '—' }}</td>
                        <td class="p-3">{{ u.two_factor ? 'On' : 'Off' }}</td>
                        <td class="p-3"><StatusPill :status="u.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('foundation.users.configure')" variant="outline" size="sm" @click="openForm(u)">Edit</Button></td>
                    </tr>
                    <tr v-if="!users.length"><td colspan="5" class="p-8 text-center text-muted-foreground">No users yet.</td></tr>
                </tbody>
            </table>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit user' : 'New user' }}</DialogTitle>
                    <DialogDescription>Roles apply to the company you are working in.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <FormField label="Name" for="u-name" :error="form.errors.name"><Input id="u-name" v-model="form.name" required /></FormField>
                    <FormField label="Email" for="u-email" :error="form.errors.email"><Input id="u-email" v-model="form.email" type="email" required /></FormField>
                    <FormField :label="editing ? 'New password (leave blank to keep)' : 'Password'" for="u-pass" :error="form.errors.password">
                        <Input id="u-pass" v-model="form.password" type="password" :required="!editing" autocomplete="new-password" />
                    </FormField>
                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm font-medium">Roles</legend>
                        <label v-for="r in roles" :key="r.id" class="flex items-center gap-2 text-sm">
                            <input v-model="form.role_ids" type="checkbox" :value="r.id" class="size-4 accent-primary" :data-testid="`role-${r.name}`"> {{ r.name }}
                        </label>
                        <p v-if="form.errors.role_ids" class="text-sm text-red-600">{{ form.errors.role_ids }}</p>
                    </fieldset>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <p v-if="form.errors.is_active" class="text-sm text-red-600">{{ form.errors.is_active }}</p>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing" data-testid="save-user">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
