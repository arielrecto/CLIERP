<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, Store, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';

type Ret = {
    id: number; number: string; vendor: string | null; vendor_id: number; order: { id: number; number: string }; date: string; reason: string; status: string; amount: string; vat: string;
    debit_memo: string | null; journal: string | null; warehouse: string | null; decision_note: string | null; lines: { sku: string | null; name: string | null; quantity: string }[];
};
type Returnable = { id: number; number: string; vendor: string | null; lines: { id: number; sku: string | null; name: string | null; accepted: string }[] };
const props = defineProps<{
    vendorReturn: Ret | null; returnable?: Returnable[]; warehouses?: { id: number; code: string; name: string; is_default: boolean }[] | null; today?: string; order_id?: string;
}>();
const isNew = computed(() => props.vendorReturn === null);
const BLANK: Ret = { id: 0, number: '', vendor: null, vendor_id: 0, order: { id: 0, number: '' }, date: '', reason: '', status: 'pending', amount: '0', vat: '0', debit_memo: null, journal: null, warehouse: null, decision_note: null, lines: [] };
const { can } = usePermissions();
const r = computed(() => props.vendorReturn ?? BLANK);
const money = (v: string) => formatMoney(Number(v));
const tabs = computed(() => isNew.value ? [] : [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }]);
const tab = ref('details');
// A new return: pick the order, then a quantity on only the lines going back.
const form = useForm({
    order_id: '', date: props.today ?? '', reason: '', lines: [] as { line_id: number; quantity: string }[],
    warehouse_id: String(props.warehouses?.find((w) => w.is_default)?.id ?? props.warehouses?.[0]?.id ?? ''),
});
const po = computed(() => props.returnable?.find((o) => String(o.id) === form.order_id));
const pick = (id: string) => { form.order_id = id; form.lines = (po.value?.lines ?? []).map((l) => ({ line_id: l.id, quantity: '' })); };
if (props.order_id) pick(props.order_id);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
form.transform((d) => ({ date: d.date, reason: d.reason, warehouse_id: d.warehouse_id || null, lines: d.lines }));
const save = () => { if (form.order_id) form.post(`/purchasing/orders/${form.order_id}/returns`); else form.setError('order_id', 'Choose the purchase order the goods came on.'); };
const discard = () => router.visit('/purchasing/returns');
const act = (a: string, data: Record<string, string> = {}) => router.post(`/purchasing/returns/${r.value.id}/${a}`, data, { preserveScroll: true });
const rejecting = ref(false);
const note = ref('');
const reject = () => { if (note.value) { act('reject', { note: note.value }); rejecting.value = false; note.value = ''; } };
</script>

<template>
    <Head :title="isNew ? 'New vendor return' : r.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'vendor_return', id: r.id }" v-model:tab="tab" :title="isNew ? 'New vendor return' : r.number" tone="sage" :tabs="tabs" :creating="isNew" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/returns" class="underline">Returns</Link> / {{ isNew ? 'New' : r.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${r.vendor_id}`" class="underline">{{ r.vendor }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ r.date }} · <Link :href="`/purchasing/orders/${r.order.id}`" class="underline" data-testid="order-link">{{ r.order.number }}</Link></RecordLine>
                <RecordLine :icon="Wallet">{{ money(r.amount) }}<template v-if="r.debit_memo"> · debit memo {{ r.debit_memo }}</template></RecordLine>
            </template>
            <template v-if="!isNew" #status>
                <StatusPill :status="r.status === 'pending' ? 'closed' : r.status === 'approved' ? 'active' : 'locked'" /><span class="text-sm text-muted-foreground" data-testid="return-status">{{ label(r.status) }}</span>
                <div v-if="r.status === 'pending' && can('purchasing.returns.approve')" class="flex gap-2">
                    <Button size="sm" data-testid="approve-return" @click="act('approve')">Approve</Button>
                    <Button size="sm" variant="outline" data-testid="reject-return" @click="rejecting = true">Reject</Button>
                </div>
            </template>

            <template v-if="isNew">
                <RecordSection title="Return">
                    <RecordField :model-value="form.order_id" label="Purchase order" type="select" :options="[{ value: '', label: 'Choose an order…' }, ...(returnable ?? []).map((o) => ({ value: String(o.id), label: `${o.number} · ${o.vendor}` }))]" :error="form.errors.order_id" @update:model-value="pick(String($event))" />
                    <RecordField v-model="form.date" label="Date" type="date" :error="form.errors.date" />
                    <RecordField v-if="warehouses" v-model="form.warehouse_id" label="Goods leave from" type="select" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" :error="form.errors.warehouse_id" />
                    <RecordField v-model="form.reason" label="Reason" :error="form.errors.reason" testid="rt-reason" />
                </RecordSection>
                <RecordSection v-if="po" title="Items going back">
                    <p class="text-sm text-muted-foreground">Enter a quantity only on the lines going back. It cannot be more than what was accepted.</p>
                    <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-sm [&_input]:h-8">
                        <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Accepted</th><th class="w-32 py-2 pl-3 font-medium">Return qty</th></tr></thead>
                        <tbody><tr v-for="(l, k) in po.lines" :key="l.id" class="border-t">
                            <td class="py-2"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td>
                            <td class="py-2 text-right tabular-nums">{{ Number(l.accepted) }}</td>
                            <td class="py-2 pl-3"><Input v-model="form.lines[k].quantity" type="number" min="0" step="0.0001" placeholder="0" :aria-label="`Return quantity ${k + 1}`" /></td>
                        </tr></tbody>
                    </table></div>
                    <p v-if="lineErrors" class="text-sm text-destructive" role="alert">{{ lineErrors }}</p>
                </RecordSection>
            </template>

            <template v-else-if="tab === 'details'">
                <RecordSection title="Return">
                    <RecordField :model-value="r.reason" label="Reason" readonly />
                    <RecordField :model-value="r.date" label="Date" readonly />
                    <RecordField v-if="r.warehouse" :model-value="r.warehouse" label="Goods leave from" readonly />
                    <RecordField v-if="r.decision_note" :model-value="r.decision_note" label="Decision note" readonly />
                    <p class="text-sm text-muted-foreground">A return is final once decided. Stock and the ledger change only when it is approved.</p>
                </RecordSection>
                <RecordSection title="Amounts">
                    <RecordField :model-value="money(r.amount)" label="Credit before VAT" readonly />
                    <RecordField :model-value="money(r.vat)" label="VAT" readonly />
                    <RecordField v-if="r.debit_memo" :model-value="r.debit_memo" label="Debit memo" readonly />
                    <RecordField v-if="r.journal" :model-value="r.journal" label="Journal entry" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else title="Items returned">
                <ul class="grid gap-1 text-sm"><li v-for="(l, i) in r.lines" :key="i" class="flex justify-between gap-3 border-t py-2"><span><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</span><span class="tabular-nums">{{ Number(l.quantity) }}</span></li></ul>
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.return" class="mt-3 text-sm text-destructive" role="alert">{{ $page.props.errors.return }}</p>

        <Dialog v-model:open="rejecting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ r.number }}</DialogTitle><DialogDescription>Say why.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="rt-reason"><Input id="rt-reason" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = false">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
