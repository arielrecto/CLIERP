<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { reactive, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { sku: string; name: string; unit: string | null; quantity: string; unit_price: string; tax_rate: string; amount: string; accepted: string; invoiced: string };
type Order = { id: number; number: string; vendor: string; date: string; expected: string | null; status: string; subtotal: string; tax_total: string; total: string; notes: string | null; decision_note: string | null; approver: string | null; can_decide: boolean; lines: Line[] };
const props = defineProps<{
    filters: { q: string; status: string | null }; statuses: string[]; orders: Paginated<Order>;
}>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));
const num = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));
const q = ref(props.filters.q);
const status = ref(props.filters.status ?? '');
const run = () => router.get('/purchasing/orders', { q: q.value || undefined, status: status.value || undefined }, { preserveState: true, replace: true });
const act = (o: Order, action: string, data: Record<string, string> = {}) => router.post(`/purchasing/orders/${o.id}/${action}`, data, { preserveScroll: true });
const tone = (s: string) => ({ for_approval: 'closed', draft: 'inactive', approved: 'active', partially_received: 'closed', received: 'active', rejected: 'locked', cancelled: 'locked' })[s] ?? 'inactive';

const rejecting = ref<Order | null>(null);
const note = ref('');
function reject() { if (rejecting.value && note.value) { act(rejecting.value, 'reject', { note: note.value }); rejecting.value = null; note.value = ''; } }
</script>

<template>
    <Head title="Purchase orders" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase orders" description="Ordered, received and invoiced quantities are kept separate. An order needs the approver for its amount before goods can be received.">
            <Button v-if="can('purchasing.orders.create')" as-child><Link href="/purchasing/orders/create" data-testid="new-order"><Plus /> New purchase order</Link></Button>
        </PageHeader>
        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <Input v-model="q" class="max-w-xs" placeholder="Search number or vendor" aria-label="Search orders" />
            <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" />
            <Button type="submit" variant="outline">Filter</Button>
        </form>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">PO</th><th class="p-3 font-medium">Vendor</th><th class="p-3 font-medium">Date</th><th class="p-3 text-right font-medium">Total</th><th class="p-3 font-medium">Approver</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <template v-for="o in orders.data" :key="o.id">
                        <tr class="border-b" :data-testid="`po-${o.number}`">
                            <td class="p-3 font-mono"><Link :href="`/purchasing/orders/${o.id}`" class="hover:underline" data-testid="po-link">{{ o.number }}</Link> <button type="button" class="text-xs text-muted-foreground hover:underline" :aria-expanded="expanded.has(o.id)" @click="toggle(o.id)">items</button></td>
                            <td class="p-3">{{ o.vendor }}</td><td class="p-3">{{ o.date }}</td><td class="p-3 text-right tabular-nums">{{ money(o.total) }}</td><td class="p-3">{{ o.approver }}</td>
                            <td class="p-3"><StatusPill :status="tone(o.status)" /><span class="ml-1 text-xs text-muted-foreground" :data-testid="`po-status-${o.number}`">{{ label(o.status) }}</span></td>
                            <td class="p-3"><div class="flex flex-wrap justify-end gap-2">
                                <Button v-if="o.status === 'draft' && can('purchasing.orders.create')" size="sm" variant="outline" :data-testid="`submit-${o.number}`" @click="act(o, 'submit')">Submit</Button>
                                <Button v-if="o.can_decide" size="sm" :data-testid="`approve-${o.number}`" @click="act(o, 'approve')">Approve</Button>
                                <Button v-if="o.can_decide" size="sm" variant="outline" @click="rejecting = o">Reject</Button>
                                <Button v-if="['draft', 'for_approval', 'approved'].includes(o.status) && can('purchasing.orders.cancel')" size="sm" variant="ghost" :data-testid="`cancel-${o.number}`" @click="act(o, 'cancel')">Cancel</Button>
                            </div></td>
                        </tr>
                        <tr v-if="expanded.has(o.id)" class="border-b bg-muted/30"><td colspan="7" class="p-3">
                            <p v-if="o.decision_note" class="mb-2 text-sm text-muted-foreground">Decision note: {{ o.decision_note }}</p>
                            <table class="w-full text-sm"><thead class="text-left text-muted-foreground"><tr><th class="py-1 font-medium">Item</th><th class="py-1 text-right font-medium">Ordered</th><th class="py-1 text-right font-medium">Received</th><th class="py-1 text-right font-medium">Invoiced</th><th class="py-1 text-right font-medium">Price</th><th class="py-1 text-right font-medium">VAT</th><th class="py-1 text-right font-medium">Amount</th></tr></thead>
                                <tbody><tr v-for="(l, i) in o.lines" :key="i"><td class="py-1"><span class="font-mono">{{ l.sku }}</span> {{ l.name }}</td><td class="py-1 text-right tabular-nums">{{ num(l.quantity) }} {{ l.unit }}</td><td class="py-1 text-right tabular-nums">{{ num(l.accepted) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.invoiced) }}</td><td class="py-1 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="py-1 text-right tabular-nums">{{ num(l.tax_rate) }}%</td><td class="py-1 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                                <tfoot><tr><td colspan="6" class="py-1 text-right text-muted-foreground">Subtotal · VAT · Total</td><td class="py-1 text-right tabular-nums">{{ money(o.subtotal) }} · {{ money(o.tax_total) }} · <strong>{{ money(o.total) }}</strong></td></tr></tfoot></table>
                        </td></tr>
                    </template>
                    <tr v-if="!orders.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No purchase orders yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="orders" />

        <Dialog :open="!!rejecting" @update:open="(v) => !v && (rejecting = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ rejecting?.number }}</DialogTitle><DialogDescription>Say why, so the buyer can correct it.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="po-reason"><Input id="po-reason" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = null">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
