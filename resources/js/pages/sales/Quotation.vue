<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, UserRound, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Line = { sku: string | null; name: string | null; unit: string | null; quantity: string; free: string; price: string; amount: string; rule: string | null };
type Quote = {
    id: number; number: string; customer: string | null; customer_id: number; date: string; valid_until: string; status: string; subtotal: string; tax: string; total: string; notes: string | null;
    lines: Line[]; order: { id: number; number: string } | null;
};
const props = defineProps<{ quotation: Quote; warehouses: { id: number; code: string; name: string; is_default: boolean }[] }>();
const { can } = usePermissions();
const q = computed(() => props.quotation);
const money = (v: string | number) => formatMoney(Number(v));
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const canEdit = computed(() => q.value.status === 'draft' && can('sales.quotations.manage'));
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }];
const tab = ref('details');

const fields = () => ({ valid_until: q.value.valid_until, notes: q.value.notes ?? '' });
const form = useForm(fields());
const save = () => form.transform((d) => ({ ...d, notes: d.notes || null })).put(`/sales/quotations/${q.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const act = (a: string) => router.post(`/sales/quotations/${q.value.id}/${a}`, {}, { preserveScroll: true });

const converting = ref(false);
const warehouse = ref(String(props.warehouses.find((w) => w.is_default)?.id ?? ''));
const convert = () => router.post(`/sales/quotations/${q.value.id}/convert`, { warehouse_id: warehouse.value || null });
</script>

<template>
    <Head :title="q.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="q.number" :initials="(q.customer ?? 'QU').slice(0, 2)" tone="pink" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/sales/quotations" class="underline">Quotations</Link> / {{ q.number }}</p></template>
            <template #lines>
                <RecordLine :icon="UserRound"><Link :href="`/contacts/${q.customer_id}`" class="underline">{{ q.customer }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ q.date }} · valid until {{ q.valid_until }}</RecordLine>
                <RecordLine :icon="Wallet">{{ money(q.total) }} <span class="text-muted-foreground">incl. VAT</span></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="q.status" />
                <div v-if="can('sales.quotations.manage')" class="flex flex-wrap justify-end gap-2">
                    <Button v-if="q.status === 'draft'" size="sm" data-testid="send-quotation" @click="act('send')">Mark as sent</Button>
                    <Button v-if="q.status === 'sent'" size="sm" data-testid="accept-quotation" @click="act('accept')">Customer accepted</Button>
                    <Button v-if="q.status === 'accepted' && can('sales.orders.create')" size="sm" data-testid="convert-quotation" @click="converting = true">Convert to order</Button>
                    <Button v-if="['draft', 'sent'].includes(q.status)" size="sm" variant="ghost" data-testid="decline-quotation" @click="act('decline')">Declined</Button>
                </div>
            </template>

            <template v-if="tab === 'details'">
                <RecordSection title="Quotation">
                    <RecordField :model-value="q.customer ?? ''" label="Customer" readonly />
                    <RecordField :model-value="q.date" label="Date" readonly />
                    <RecordField v-model="form.valid_until" label="Valid until" type="date" :readonly="!canEdit" :error="form.errors.valid_until" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft quotation can be changed.</p>
                </RecordSection>
                <RecordSection v-if="q.order" title="Sales order">
                    <p class="text-sm">Became <Link :href="`/sales/orders/${q.order.id}`" class="underline" data-testid="order-link">{{ q.order.number }}</Link>.</p>
                </RecordSection>
                <RecordSection title="Amounts">
                    <RecordField :model-value="money(q.subtotal)" label="Subtotal" readonly />
                    <RecordField :model-value="money(q.tax)" label="VAT" readonly />
                    <RecordField :model-value="money(q.total)" label="Total" readonly />
                </RecordSection>
            </template>

            <RecordSection v-else title="Items">
                <div class="overflow-x-auto"><table class="w-full min-w-[520px] text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-2 font-medium">Item</th><th class="py-2 text-right font-medium">Quantity</th><th class="py-2 text-right font-medium">Price</th><th class="py-2 text-right font-medium">Amount</th></tr></thead>
                    <tbody><tr v-for="(l, i) in q.lines" :key="i" class="border-t"><td class="py-2">{{ l.name }}<span v-if="l.rule" class="text-muted-foreground"> · {{ l.rule }}</span></td><td class="py-2 text-right tabular-nums">{{ qty(l.quantity) }} {{ l.unit }}<span v-if="Number(l.free) > 0"> + {{ qty(l.free) }} free</span></td><td class="py-2 text-right tabular-nums">{{ money(l.price) }}</td><td class="py-2 text-right tabular-nums">{{ money(l.amount) }}</td></tr></tbody>
                </table></div>
            </RecordSection>
        </RecordSheet>
        <p v-if="$page.props.errors?.document" class="mt-3 text-sm text-destructive" role="alert" data-testid="doc-error">{{ $page.props.errors.document }}</p>

        <Dialog v-model:open="converting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Convert {{ q.number }}</DialogTitle><DialogDescription>Choose where the goods will leave from. The order starts as a draft; approving it sets the stock aside.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="convert">
                    <FormField v-if="warehouses.length" label="From warehouse" for="q-wh"><NativeSelect id="q-wh" v-model="warehouse" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="converting = false">Cancel</Button><Button type="submit" data-testid="confirm-convert">Create order</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
