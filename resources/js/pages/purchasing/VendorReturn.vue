<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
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
const props = defineProps<{ vendorReturn: Ret }>();
const { can } = usePermissions();
const r = computed(() => props.vendorReturn);
const money = (v: string) => formatMoney(Number(v));
const tabs = [{ key: 'details', label: 'Details' }, { key: 'lines', label: 'Items' }];
const tab = ref('details');
const act = (a: string, data: Record<string, string> = {}) => router.post(`/purchasing/returns/${r.value.id}/${a}`, data, { preserveScroll: true });
const rejecting = ref(false);
const note = ref('');
const reject = () => { if (note.value) { act('reject', { note: note.value }); rejecting.value = false; note.value = ''; } };
</script>

<template>
    <Head :title="r.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="r.number" :initials="(r.vendor ?? 'RT').slice(0, 2)" tone="sage" :tabs="tabs">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/returns" class="underline">Returns</Link> / {{ r.number }}</p></template>
            <template #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${r.vendor_id}`" class="underline">{{ r.vendor }}</Link></RecordLine>
                <RecordLine :icon="CalendarDays">{{ r.date }} · <Link :href="`/purchasing/orders/${r.order.id}`" class="underline" data-testid="order-link">{{ r.order.number }}</Link></RecordLine>
                <RecordLine :icon="Wallet">{{ money(r.amount) }}<template v-if="r.debit_memo"> · debit memo {{ r.debit_memo }}</template></RecordLine>
            </template>
            <template #status>
                <StatusPill :status="r.status === 'pending' ? 'closed' : r.status === 'approved' ? 'active' : 'locked'" /><span class="text-sm text-muted-foreground" data-testid="return-status">{{ label(r.status) }}</span>
                <div v-if="r.status === 'pending' && can('purchasing.returns.approve')" class="flex gap-2">
                    <Button size="sm" data-testid="approve-return" @click="act('approve')">Approve</Button>
                    <Button size="sm" variant="outline" data-testid="reject-return" @click="rejecting = true">Reject</Button>
                </div>
            </template>

            <template v-if="tab === 'details'">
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
