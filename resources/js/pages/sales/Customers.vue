<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';

type Customer = { id: number; name: string; type: string; terms: string | null; credit_limit: string; open_orders: string; hold: boolean; hold_reason: string | null; active: boolean; phone: string | null; email: string | null };
const props = defineProps<{ filters: { type: string }; types: string[]; customers: Customer[]; kpis: { total: number; on_hold: number; open_orders: string } }>();
const { can } = usePermissions();
const type = ref(props.filters.type);
const run = () => router.get('/sales/customers', type.value ? { type: type.value } : {}, { preserveState: true, replace: true });
const editing = ref<Customer | null>(null);
const form = useForm({ customer_type: 'trade', credit_hold: false, hold_reason: '' });
function start(c: Customer) { editing.value = c; form.clearErrors(); form.customer_type = c.type; form.credit_hold = c.hold; form.hold_reason = c.hold_reason ?? ''; }
const save = () => editing.value && form.put(`/sales/customers/${editing.value.id}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });
const used = (c: Customer) => (Number(c.credit_limit) > 0 ? Math.round((Number(c.open_orders) / Number(c.credit_limit)) * 100) : null);
</script>

<template>
    <Head title="Customers" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Customers" description="Customers are contacts marked as customers. Add or edit their details, terms and credit limit in Contacts; set their sales type and credit hold here." />
        <KpiRow>
            <KpiCard :value="String(kpis.total)" label="Customers" tone="pink" />
            <KpiCard :value="String(kpis.on_hold)" label="On credit hold" :warn="kpis.on_hold > 0" />
            <KpiCard :value="formatMoney(Number(kpis.open_orders))" label="Open orders" note="Approved, not yet delivered" tone="pink" />
        </KpiRow>
        <NativeSelect v-model="type" aria-label="Customer type" class="w-52" :options="[{ value: '', label: 'All types' }, ...types.map((t) => ({ value: t, label: label(t) }))]" @update:model-value="run" />
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Customer</th><th class="p-3 font-medium">Type</th><th class="p-3 font-medium">Terms</th><th class="p-3 text-right font-medium">Credit limit</th><th class="p-3 text-right font-medium">Open orders</th><th class="p-3 font-medium">Credit</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="c in customers" :key="c.id" class="border-b last:border-0" :data-testid="`customer-${c.name}`">
                        <td class="p-3"><b>{{ c.name }}</b><span class="block text-xs text-muted-foreground">{{ c.phone }} {{ c.email }}</span></td>
                        <td class="p-3">{{ label(c.type) }}</td>
                        <td class="p-3">{{ c.terms }}</td>
                        <td class="p-3 text-right tabular-nums">{{ Number(c.credit_limit) > 0 ? formatMoney(Number(c.credit_limit)) : 'No limit' }}</td>
                        <td class="p-3 text-right tabular-nums">{{ formatMoney(Number(c.open_orders)) }}<span v-if="used(c) !== null" class="block text-xs text-muted-foreground">{{ used(c) }}% of limit</span></td>
                        <td class="p-3"><StatusPill :status="c.hold ? 'on_hold' : 'active'" /><span v-if="c.hold_reason" class="block text-xs text-muted-foreground">{{ c.hold_reason }}</span></td>
                        <td class="p-3 text-right"><Button v-if="can('sales.customers.manage')" size="sm" variant="ghost" @click="start(c)">Edit</Button></td>
                    </tr>
                    <tr v-if="!customers.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No customers yet. Mark a contact as a customer in Contacts.</td></tr>
                </tbody>
            </table>
        </div>
        <Dialog :open="editing !== null" @update:open="(v) => !v && (editing = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>{{ editing?.name }}</DialogTitle><DialogDescription>The type picks which price lists apply. A credit hold stops new orders from being approved.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Customer type" for="c-type" :error="form.errors.customer_type"><NativeSelect id="c-type" v-model="form.customer_type" :options="types.map((t) => ({ value: t, label: label(t) }))" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.credit_hold" type="checkbox" class="size-4 accent-primary" data-testid="credit-hold"> Credit hold</label>
                    <FormField v-if="form.credit_hold" label="Reason" for="c-why"><Input id="c-why" v-model="form.hold_reason" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="editing = null">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-customer">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
