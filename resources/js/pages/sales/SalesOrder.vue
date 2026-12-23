<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, UserRound, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';

type Line = { sku: string | null; name: string | null; unit: string | null; quantity: string; free: string; price: string; amount: string; rule: string | null; delivered: string };
type Order = {
    id: number; number: string; customer: string | null; customer_id: number; date: string; delivery_date: string | null; status: string; warehouse_id: number | null; warehouse: string | null;
    address: string | null; notes: string | null; from_quote: boolean; salesperson_id: number | null; subtotal: string; tax: string; total: string; lines: Line[];
    invoices: { id: number; number: string; date: string; status: string; total: string }[];
};
const props = defineProps<{ order: Order; warehouses: { id: number; code: string; name: string }[]; salespeople: { id: number; name: string }[]; viaLogistics: boolean }>();
const { can } = usePermissions();
const o = computed(() => props.order);
const money = (v: string | number) => formatMoney(Number(v));
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const canEdit = computed(() => o.value.status === 'draft' && can('sales.orders.create'));
const canDeliver = computed(() => ['approved', 'partially_delivered'].includes(o.value.status) && o.value.lines.some((l) => Number(l.delivered) < Number(l.quantity) + Number(l.free) - 1e-9) && can('sales.orders.deliver'));
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }, { key: 'invoices', label: 'Invoices' }];
const tab = ref('details');

const fields = () => ({
    salesperson_id: o.value.salesperson_id ? String(o.value.salesperson_id) : '', delivery_date: o.value.delivery_date ?? '', warehouse_id: o.value.warehouse_id ? String(o.value.warehouse_id) : '',
    delivery_address: o.value.address ?? '', notes: o.value.notes ?? '',
});
const form = useForm(fields());
const save = () => form.transform((d) => ({ ...d, salesperson_id: d.salesperson_id || null, delivery_date: d.delivery_date || null, warehouse_id: d.warehouse_id || null, delivery_address: d.delivery_address || null, notes: d.notes || null }))
    .put(`/sales/orders/${o.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const act = (a: string) => router.post(`/sales/orders/${o.value.id}/${a}`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="o.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="o.number" :initials="(o.customer ?? 'SO').slice(0, 2)" tone="pink" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/orders" class="underline">Sales orders</Link> / {{ o.number }}</p></template>
            <template #lines>
                <RecordLine :icon="UserRound"><Link :href="`/contacts/${o.customer_id}`" class="underline">{{ o.customer }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ o.date }}<template v-if="o.delivery_date"> · deliver by {{ o.delivery_date }}</template><template v-if="o.from_quote"> · from a quotation</template></RecordLine>
                <RecordLine :icon="Wallet">{{ money(o.total) }} <span class="text-muted-foreground">incl. VAT</span></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="o.status" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="o.status === 'draft' && can('sales.orders.approve')" size="sm" data-testid="approve-order" @click="act('approve')">Approve</Button>
                    <Button v-if="canDeliver && viaLogistics" size="sm" data-testid="send-order" @click="act('send')">Send to Logistics</Button>
                    <Button v-if="canDeliver && !viaLogistics" size="sm" data-testid="deliver-order" @click="act('deliver')">Deliver now</Button>
                    <Button v-if="['draft', 'approved'].includes(o.status) && can('sales.orders.create')" size="sm" variant="ghost" data-testid="cancel-order" @click="act('cancel')">Cancel</Button>
                </div>
            </template>

            <template v-if="tab === 'details'">
                <RecordSection title="Order">
                    <RecordField :model-value="o.customer ?? ''" label="Customer" readonly />
                    <RecordField :model-value="o.date" label="Order date" readonly />
                    <RecordField v-if="salespeople.length" v-model="form.salesperson_id" label="Salesperson" type="select" :options="[{ value: '', label: 'None' }, ...salespeople.map((s) => ({ value: String(s.id), label: s.name }))]" :readonly="!canEdit" :error="form.errors.salesperson_id" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft order can be changed.</p>
                </RecordSection>
                <RecordSection title="Delivery">
                    <RecordField v-model="form.delivery_date" label="Deliver by" type="date" :readonly="!canEdit" :error="form.errors.delivery_date" />
                    <RecordField v-if="warehouses.length" v-model="form.warehouse_id" label="From warehouse" type="select" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" :readonly="!canEdit" :error="form.errors.warehouse_id" />
                    <RecordField v-model="form.delivery_address" label="Delivery address" placeholder="Customer's delivery address" :readonly="!canEdit" />
                </RecordSection>
                <RecordSection title="Amounts">
                    <RecordField :model-value="money(o.subtotal)" label="Subtotal" readonly />
                    <RecordField :model-value="money(o.tax)" label="VAT" readonly />
                    <RecordField :model-value="money(o.total)" label="Total" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else-if="tab === 'lines'" title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[560px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Ordered</th><th class="py-2 text-right font-medium">Delivered</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, i) in o.lines" :key="i" class="border-t"><td class="py-2">{{ l.name }}<span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></td><td class="py-2 text-right tabular-nums">{{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span></td><td class="py-2 text-right tabular-nums">{{ qty(l.delivered) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
            </RecordSection>

            <RecordSection v-else title="Invoices">
                <p v-if="!o.invoices.length" class="text-sm text-muted-foreground">No invoice made from this order yet.</p>
                <ul class="grid gap-1 text-sm"><li v-for="i in o.invoices" :key="i.id" class="flex flex-wrap items-center gap-4"><span class="font-mono">{{ i.number }}</span><span>{{ i.date }}</span><span class="tabular-nums">{{ money(i.total) }}</span><StatusPill :status="i.status" /></li></ul>
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.document" class="mt-3 text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>
    </div>
</template>
