<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Rule = { id: number; label: string; up_to: string | null; permission: string };
const props = defineProps<{ rules: Rule[] }>();
const { can } = usePermissions();
const editing = ref<Rule | null>(null);
const form = useForm({ up_to: '' });
const from = (i: number) => (i === 0 ? 'Up to' : `Over ${formatMoney(Number(props.rules[i - 1].up_to))}, up to`);
function edit(r: Rule) {
    form.clearErrors();
    form.up_to = r.up_to ?? '';
    editing.value = r;
}
function save() {
    if (editing.value) form.put(`/purchasing/approvals/${editing.value.id}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
</script>

<template>
    <Head title="Purchase approvals" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase approvals" description="Who must approve a requisition or purchase order, by amount. The permission on each rung is granted through Roles; anyone on a higher rung may also approve a smaller document." />
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[560px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Amount</th><th class="p-3 font-medium">Approver</th><th class="p-3 font-medium">Permission</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="(r, i) in rules" :key="r.id" class="border-b last:border-0" :data-testid="`rule-${r.permission}`">
                        <td class="p-3 tabular-nums">{{ r.up_to ? `${from(i)} ${formatMoney(Number(r.up_to))}` : `Over ${formatMoney(Number(rules[i - 1].up_to))}` }}</td>
                        <td class="p-3 font-medium">{{ r.label }}</td><td class="p-3 font-mono text-xs">{{ r.permission }}</td>
                        <td class="p-3 text-right"><Button v-if="can('purchasing.approvals.configure') && r.up_to" variant="outline" size="sm" @click="edit(r)">Edit limit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="rounded-xl bg-accent p-3 text-sm" role="note">The prototype disagrees with itself: Requisitions says amounts over ₱100,000 need the general manager, while Approvals gives ₱50,001–₱250,000 to the purchasing manager. These defaults follow the Approvals page. Confirm with management and adjust the limits here.</p>

        <Dialog :open="!!editing" @update:open="(v) => !v && (editing = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>{{ editing?.label }} limit</DialogTitle><DialogDescription>The limit must sit between the rungs on either side.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Up to (₱)" for="rule-limit" :error="form.errors.up_to"><Input id="rule-limit" v-model="form.up_to" type="number" min="1" step="0.01" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="editing = null">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-rule">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
