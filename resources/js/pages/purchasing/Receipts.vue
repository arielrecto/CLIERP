<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { PackageCheck } from '@lucide/vue';
import { computed, reactive } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import type { Paginated } from '@/types';
import { ref } from 'vue';

type RLine = { sku: string; name: string; received: string; accepted: string; rejected: string; reason: string | null; backordered: string };
type Receipt = { id: number; number: string; po: string; vendor: string; date: string; warehouse: string | null; note: string | null; lines: RLine[] };
type DueLine = { id: number; sku: string; name: string; unit: string | null; ordered: string; outstanding: string };
type Due = { id: number; number: string; vendor: string; lines: DueLine[] };
const props = defineProps<{ receipts: Paginated<Receipt>; receivable: Due[]; warehouses: { id: number; code: string; name: string; is_default: boolean }[] | null; today: string }>();
const { can } = usePermissions();
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));

const target = ref<Due | null>(null);
const form = useForm({ date: props.today, warehouse_id: '', note: '', lines: [] as { line_id: number; received: string; accepted: string; reject_reason: string }[] });
const rejected = (l: { received: string; accepted: string }) => Math.max(0, Number(l.received || 0) - Number(l.accepted || 0));
function start(po: Due) {
    form.reset();
    form.clearErrors();
    form.date = props.today;
    form.warehouse_id = String(props.warehouses?.find((w) => w.is_default)?.id ?? props.warehouses?.[0]?.id ?? '');
    form.lines = po.lines.map((l) => ({ line_id: l.id, received: l.outstanding, accepted: l.outstanding, reject_reason: '' }));
    target.value = po;
}
const submit = () => target.value && form.transform((d) => ({ ...d, warehouse_id: d.warehouse_id || null })).post(`/purchasing/orders/${target.value.id}/receipts`, { preserveScroll: true, onSuccess: () => (target.value = null) });
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m));
const lineOf = computed(() => (i: number) => target.value?.lines[i]);
</script>

<template>
    <Head title="Goods receipts" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Goods receipts" description="Record what arrived against an approved order: received, accepted and rejected. Only the accepted quantity enters stock; the rest of the order stays on backorder." />

        <section v-if="can('purchasing.receipts.create')" class="rounded-2xl border bg-card p-5" aria-labelledby="due-title">
            <h2 id="due-title" class="text-lg font-semibold">Orders waiting for goods</h2>
            <ul class="mt-3 grid gap-2">
                <li v-for="po in receivable" :key="po.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3" :data-testid="`due-${po.number}`">
                    <div><span class="font-mono">{{ po.number }}</span> · {{ po.vendor }}<span class="block text-sm text-muted-foreground">{{ po.lines.map((l) => `${l.sku} × ${num(l.outstanding)}`).join(', ') }}</span></div>
                    <Button size="sm" :data-testid="`receive-${po.number}`" @click="start(po)"><PackageCheck /> Receive</Button>
                </li>
                <li v-if="!receivable.length" class="text-sm text-muted-foreground">No approved orders are waiting for goods.</li>
            </ul>
        </section>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[720px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Receipt</th><th class="p-3 font-medium">Order</th><th class="p-3 font-medium">Vendor</th><th class="p-3 font-medium">Date</th><th class="p-3 font-medium">Warehouse</th></tr></thead>
                <tbody>
                    <template v-for="g in receipts.data" :key="g.id">
                        <tr class="border-b" :data-testid="`gr-${g.number}`"><td class="p-3 font-mono"><button type="button" class="hover:underline" :aria-expanded="expanded.has(g.id)" @click="toggle(g.id)">{{ g.number }}</button></td><td class="p-3 font-mono">{{ g.po }}</td><td class="p-3">{{ g.vendor }}</td><td class="p-3">{{ g.date }}</td><td class="p-3">{{ g.warehouse ?? '—' }}</td></tr>
                        <tr v-if="expanded.has(g.id)" class="border-b bg-muted/30"><td colspan="5" class="p-3">
                            <table class="w-full text-sm"><thead class="text-left text-muted-foreground"><tr><th class="py-1 font-medium">Item</th><th class="py-1 text-right font-medium">Received</th><th class="py-1 text-right font-medium">Accepted</th><th class="py-1 text-right font-medium">Rejected</th><th class="py-1 text-right font-medium">Backordered</th></tr></thead>
                                <tbody><tr v-for="(l, i) in g.lines" :key="i"><td class="py-1"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}<span v-if="l.reason" class="block text-xs text-muted-foreground">Rejected: {{ l.reason }}</span></td><td class="py-1 text-right tabular-nums">{{ num(l.received) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.accepted) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.rejected) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.backordered) }}</td></tr></tbody></table>
                        </td></tr>
                    </template>
                    <tr v-if="!receipts.data.length"><td colspan="5" class="p-6 text-center text-muted-foreground">No goods receipts yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="receipts" />

        <Dialog :open="!!target" @update:open="(v) => !v && (target = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader><DialogTitle>Receive goods for {{ target?.number }}</DialogTitle><DialogDescription>Accepted ≤ received. If you reject anything, give the reason. Quantities are in the order's unit.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Date received" for="gr-date" :error="form.errors.date"><Input id="gr-date" v-model="form.date" type="date" required /></FormField>
                        <FormField v-if="warehouses" label="Receive into" for="gr-wh" :error="form.errors.warehouse_id"><NativeSelect id="gr-wh" v-model="form.warehouse_id" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    </div>
                    <div v-for="(l, i) in form.lines" :key="l.line_id" class="grid items-end gap-2 rounded-xl border p-3 sm:grid-cols-[1fr_6rem_6rem_1fr]">
                        <div class="text-sm"><span class="font-mono">{{ lineOf(i)?.sku }}</span> {{ lineOf(i)?.name }}<span class="block text-muted-foreground">Due {{ num(lineOf(i)?.outstanding ?? '0') }} {{ lineOf(i)?.unit }}</span></div>
                        <FormField label="Received" :for="`gr-rec-${i}`"><Input :id="`gr-rec-${i}`" v-model="l.received" type="number" min="0" step="0.0001" /></FormField>
                        <FormField label="Accepted" :for="`gr-acc-${i}`"><Input :id="`gr-acc-${i}`" v-model="l.accepted" type="number" min="0" step="0.0001" /></FormField>
                        <FormField v-if="rejected(l) > 0" label="Reason for rejecting" :for="`gr-why-${i}`"><Input :id="`gr-why-${i}`" v-model="l.reject_reason" placeholder="e.g. torn sacks" /></FormField>
                    </div>
                    <FormField label="Note" for="gr-note"><Input id="gr-note" v-model="form.note" /></FormField>
                    <p v-for="(m, k) in lineErrors" :key="k" class="text-sm text-red-600" role="alert" data-testid="gr-error">{{ m }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="target = null">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-receipt">Record receipt</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
