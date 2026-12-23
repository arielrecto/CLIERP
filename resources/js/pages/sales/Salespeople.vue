<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';

type Plan = { id: number; name: string; kind: string; rate: string; over_target_rate: string | null; bonus: string | null; per_unit: string | null; is_active: boolean };
const props = defineProps<{ people: { id: number; name: string; territory: string | null; target: string; plan_id: number | null; plan: string | null; is_active: boolean }[]; plans: Plan[]; kinds: string[]; employees: { id: number; code: string; name: string; position: string | null }[] }>();
const { can } = usePermissions();
const describe = (p: Plan) => ({ flat: `${Number(p.rate)}% of net sales`, tiered: `${Number(p.rate)}% up to target, ${Number(p.over_target_rate ?? p.rate)}% beyond`, bonus: `${Number(p.rate)}% plus ${formatMoney(Number(p.bonus ?? 0))} when target is met`, per_unit: `${formatMoney(Number(p.per_unit ?? 0))} per unit` })[p.kind] ?? p.kind;

const open = ref(false);
const form = useForm({ employee_id: '', name: '', territory: '', monthly_target: '', commission_plan_id: '' });
const save = () => form.transform((d) => ({ ...d, employee_id: d.employee_id || null, territory: d.territory || null, monthly_target: d.monthly_target || null, commission_plan_id: d.commission_plan_id || null }))
    .post('/sales/salespeople', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });

const planOpen = ref(false);
const plan = useForm({ name: '', kind: 'flat', rate: '', over_target_rate: '', bonus: '', per_unit: '' });
const savePlan = () => plan.transform((d) => ({ ...d, rate: d.rate || null, over_target_rate: d.over_target_rate || null, bonus: d.bonus || null, per_unit: d.per_unit || null }))
    .post('/sales/commission-plans', { preserveScroll: true, onSuccess: () => { planOpen.value = false; plan.reset(); } });
</script>

<template>
    <Head title="Salespeople" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Salespeople and commission plans" description="Credit sales to a salesperson on the order. Commission is worked out monthly from the plan.">
            <Button v-if="can('sales.salespeople.manage')" variant="outline" data-testid="new-plan" @click="planOpen = true">New plan</Button>
            <Button v-if="can('sales.salespeople.manage')" data-testid="new-person" @click="open = true"><Plus /> Add salesperson</Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Name</th><th class="p-3">Territory</th><th class="p-3 text-right">Monthly target</th><th class="p-3">Plan</th><th class="p-3">Status</th></tr></thead>
                <tbody>
                    <tr v-for="p in people" :key="p.id" class="border-t" :data-testid="`person-${p.name}`"><td class="p-3 font-medium"><Link :href="`/sales/salespeople/${p.id}`" class="hover:underline" data-testid="person-link">{{ p.name }}</Link></td><td class="p-3">{{ p.territory }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(p.target)) }}</td><td class="p-3">{{ p.plan ?? 'No plan' }}</td><td class="p-3"><StatusPill :status="p.is_active ? 'active' : 'inactive'" /></td></tr>
                    <tr v-if="!people.length"><td colspan="5" class="p-6 text-center text-muted-foreground">No salespeople yet.</td></tr>
                </tbody>
            </table>
        </div>
        <section class="grid gap-2" aria-labelledby="plans-title">
            <h2 id="plans-title" class="font-heading text-base font-semibold">Commission plans</h2>
            <ul class="grid gap-1 text-sm"><li v-for="p in plans" :key="p.id" class="flex flex-wrap justify-between gap-2 rounded-xl border bg-card px-4 py-2" :data-testid="`plan-${p.name}`"><span>{{ p.name }} <span class="text-muted-foreground">· {{ label(p.kind) }}</span></span><span class="text-muted-foreground">{{ describe(p) }}</span></li>
                <li v-if="!plans.length" class="text-muted-foreground">No plans yet.</li></ul>
        </section>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Add a salesperson</DialogTitle><DialogDescription>They can then be picked on sales orders.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField v-if="employees.length" label="Employee" for="sp-emp" :error="form.errors.employee_id"><NativeSelect id="sp-emp" v-model="form.employee_id" :options="[{ value: '', label: 'Not an employee' }, ...employees.map((e) => ({ value: String(e.id), label: `${e.name} · ${e.code}` }))]" /></FormField>
                    <FormField :label="form.employee_id ? 'Name (optional, uses the employee name)' : 'Name'" for="sp-name" :error="form.errors.name"><Input id="sp-name" v-model="form.name" :required="!form.employee_id" /></FormField>
                    <FormField label="Territory" for="sp-terr"><Input id="sp-terr" v-model="form.territory" /></FormField>
                    <FormField label="Monthly target" for="sp-target"><Input id="sp-target" v-model="form.monthly_target" type="number" step="0.01" min="0" /></FormField>
                    <FormField label="Commission plan" for="sp-plan" :error="form.errors.commission_plan_id"><NativeSelect id="sp-plan" v-model="form.commission_plan_id" :options="[{ value: '', label: 'No plan' }, ...plans.map((p) => ({ value: String(p.id), label: p.name }))]" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-person">Add</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="planOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>New commission plan</DialogTitle><DialogDescription>Percentages are of net sales without VAT.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="savePlan">
                    <FormField label="Name" for="pl-name" :error="plan.errors.name"><Input id="pl-name" v-model="plan.name" required /></FormField>
                    <FormField label="Kind" for="pl-kind"><NativeSelect id="pl-kind" v-model="plan.kind" :options="kinds.map((k) => ({ value: k, label: label(k) }))" /></FormField>
                    <FormField v-if="plan.kind !== 'per_unit'" label="Rate (%)" for="pl-rate" :error="plan.errors.rate"><Input id="pl-rate" v-model="plan.rate" type="number" step="0.01" min="0" /></FormField>
                    <FormField v-if="plan.kind === 'tiered'" label="Rate beyond target (%)" for="pl-over"><Input id="pl-over" v-model="plan.over_target_rate" type="number" step="0.01" min="0" /></FormField>
                    <FormField v-if="plan.kind === 'bonus'" label="Bonus when target is met" for="pl-bonus"><Input id="pl-bonus" v-model="plan.bonus" type="number" step="0.01" min="0" /></FormField>
                    <FormField v-if="plan.kind === 'per_unit'" label="Amount per unit" for="pl-unit"><Input id="pl-unit" v-model="plan.per_unit" type="number" step="0.01" min="0" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="planOpen = false">Cancel</Button><Button type="submit" :disabled="plan.processing" data-testid="save-plan">Create plan</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
