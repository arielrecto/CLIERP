<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Undo2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Ret = { id: number; number: string; vendor: string | null; order: string; date: string; reason: string; status: string; amount: string; vat: string; debit_memo: string | null; warehouse: string | null; decision_note: string | null; lines: { sku: string | null; name: string | null; quantity: string }[] };
type Returnable = { id: number; number: string; vendor: string | null; lines: { id: number; sku: string | null; name: string | null; accepted: string }[] };
const props = defineProps<{ returns: Paginated<Ret>; returnable: Returnable[]; warehouses: { id: number; code: string; name: string; is_default: boolean }[] | null; today: string }>();
const { can } = usePermissions();
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });

const target = ref<Returnable | null>(null);
const form = useForm({ date: props.today, reason: '', warehouse_id: '', lines: [] as { line_id: number; quantity: string }[] });
function start(po: Returnable) {
    form.reset(); form.clearErrors(); form.date = props.today;
    form.warehouse_id = String(props.warehouses?.find((w) => w.is_default)?.id ?? props.warehouses?.[0]?.id ?? '');
    form.lines = po.lines.map((l) => ({ line_id: l.id, quantity: '' }));
    target.value = po;
}
const submit = () => target.value && form.transform((d) => ({ ...d, warehouse_id: d.warehouse_id || null })).post(`/purchasing/orders/${target.value.id}/returns`, { preserveScroll: true, onSuccess: () => (target.value = null) });
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m));
const approve = (r: Ret) => router.post(`/purchasing/returns/${r.id}/approve`, {}, { preserveScroll: true });
const rejecting = ref<Ret | null>(null);
const note = ref('');
function reject() { if (rejecting.value && note.value) { router.post(`/purchasing/returns/${rejecting.value.id}/reject`, { note: note.value }, { preserveScroll: true }); rejecting.value = null; note.value = ''; } }
</script>

<template>
    <Head title="Vendor returns" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Vendor returns" description="Send accepted goods back. Approval takes them out of stock at cost, reverses what was already invoiced with a debit memo, and puts the quantity back on backorder." />

        <SectionCard v-if="can('purchasing.returns.create')" title="Orders with goods received" subtitle="Choose one to start a return">
            <ul class="grid gap-2">
                <li v-for="po in returnable" :key="po.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3" :data-testid="`returnable-${po.number}`">
                    <div><span class="font-mono">{{ po.number }}</span> · {{ po.vendor }}<span class="block text-sm text-muted-foreground">{{ po.lines.map((l) => `${l.sku} × ${num(l.accepted)}`).join(', ') }}</span></div>
                    <Button size="sm" variant="outline" :data-testid="`return-${po.number}`" @click="start(po)"><Undo2 /> Return goods</Button>
                </li>
                <li v-if="!returnable.length" class="text-sm text-muted-foreground">Nothing received yet, so there is nothing to return.</li>
            </ul>
        </SectionCard>

        <SectionCard title="Returns">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Return</th><th class="p-2 font-medium">Vendor</th><th class="p-2 font-medium">Items</th><th class="p-2 font-medium">Reason</th><th class="p-2 text-right font-medium">Value</th><th class="p-2 font-medium">Debit memo</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                    <tbody>
                        <tr v-for="r in returns.data" :key="r.id" class="border-b last:border-0" :data-testid="`ret-${r.number}`">
                            <td class="p-2 font-mono"><Link :href="`/purchasing/returns/${r.id}`" class="hover:underline" data-testid="return-link">{{ r.number }}</Link><span class="block text-xs text-muted-foreground">{{ r.order }} · {{ r.date }}</span></td>
                            <td class="p-2">{{ r.vendor }}</td><td class="p-2">{{ r.lines.map((l) => `${l.name} × ${num(l.quantity)}`).join(', ') }}</td>
                            <td class="p-2">{{ r.reason }}<span v-if="r.decision_note" class="block text-xs text-muted-foreground">{{ r.decision_note }}</span></td>
                            <td class="p-2 text-right tabular-nums">{{ formatMoney(Number(r.amount)) }}</td><td class="p-2 font-mono" :data-testid="`dm-${r.number}`">{{ r.debit_memo ?? '—' }}</td>
                            <td class="p-2"><StatusPill :status="r.status" /></td>
                            <td class="p-2"><div v-if="r.status === 'pending' && can('purchasing.returns.approve')" class="flex justify-end gap-2"><Button size="sm" :data-testid="`approve-${r.number}`" @click="approve(r)">Approve</Button><Button size="sm" variant="outline" @click="rejecting = r">Reject</Button></div></td>
                        </tr>
                        <tr v-if="!returns.data.length"><td colspan="8" class="p-6 text-center text-muted-foreground">No returns yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>
        <Pagination :page="returns" />

        <Dialog :open="!!target" @update:open="(v) => !v && (target = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Return goods on {{ target?.number }}</DialogTitle><DialogDescription>Enter a quantity only on the lines going back. It cannot be more than what was accepted.</DialogDescription></DialogHeader>
                <form v-if="target" class="grid gap-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Date" for="rt-date" :error="form.errors.date"><Input id="rt-date" v-model="form.date" type="date" required /></FormField>
                        <FormField v-if="warehouses" label="Leaving from" for="rt-wh" :error="form.errors.warehouse_id"><NativeSelect id="rt-wh" v-model="form.warehouse_id" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    </div>
                    <FormField v-for="(l, i) in target.lines" :key="l.id" :label="`${l.name} (accepted ${num(l.accepted)})`" :for="`rt-q-${l.id}`"><Input :id="`rt-q-${l.id}`" v-model="form.lines[i].quantity" type="number" min="0" step="0.0001" placeholder="0" /></FormField>
                    <FormField label="Reason" for="rt-reason" :error="form.errors.reason"><Input id="rt-reason" v-model="form.reason" required /></FormField>
                    <p v-for="(m, k) in lineErrors" :key="k" class="text-sm text-red-600" role="alert">{{ m }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="target = null">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-return">Request return</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!rejecting" @update:open="(v) => !v && (rejecting = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ rejecting?.number }}</DialogTitle><DialogDescription>Say why, so the warehouse knows.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="rt-rej"><Input id="rt-rej" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = null">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
