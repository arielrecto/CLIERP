<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, FileSignature, Store } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Agreement = { id: number; number: string; vendor: string | null; vendor_id: number; item: string; type: string; base_price: string | null; valid_from: string; valid_to: string; state: string; notes: string | null; summary: string };
const props = defineProps<{ agreement: Agreement; types: Record<string, string> }>();
const { can } = usePermissions();
const a = computed(() => props.agreement);
const canEdit = computed(() => can('purchasing.agreements.manage'));
const tabs = [{ key: 'details', label: 'Details' }];
const tab = ref('details');

const fields = () => ({ valid_from: a.value.valid_from, valid_to: a.value.valid_to, notes: a.value.notes ?? '' });
const form = useForm(fields());
const save = () => form.transform((d) => ({ ...d, notes: d.notes || null })).put(`/purchasing/agreements/${a.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { form.reset(); form.clearErrors(); };
const toggle = () => router.post(`/purchasing/agreements/${a.value.id}/toggle`, {}, { preserveScroll: true });

const checking = ref(false);
const qty = ref('100');
const result = ref<{ unit_price: string; free_quantity: string; total: string; saving: string; note: string | null } | null>(null);
async function check() {
    if (!qty.value) return;
    const r = await fetch(`/purchasing/agreements/${a.value.id}/check?quantity=${encodeURIComponent(qty.value)}`, { headers: { Accept: 'application/json' } });
    result.value = r.ok ? await r.json() : null;
}
function openCheck() { checking.value = true; result.value = null; void check(); }
</script>

<template>
    <Head :title="a.number" />
    <div class="p-4 md:p-6">
        <RecordSheet v-model:tab="tab" :title="a.number" :initials="(a.vendor ?? 'AG').slice(0, 2)" tone="sage" :tabs="tabs" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/agreements" class="underline">Agreements</Link> / {{ a.number }}</p></template>
            <template #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${a.vendor_id}`" class="underline">{{ a.vendor }}</Link> · {{ a.item }}</RecordLine>
                <RecordLine :icon="FileSignature">{{ types[a.type] }}<template v-if="a.summary"> · {{ a.summary }}</template></RecordLine>
                <RecordLine :icon="CalendarDays">{{ a.valid_from }} → {{ a.valid_to }}</RecordLine>
            </template>
            <template #status>
                <StatusPill :status="a.state" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="a.base_price" size="sm" variant="outline" data-testid="price-check-open" @click="openCheck">Price check</Button>
                    <Button v-if="canEdit" size="sm" variant="ghost" data-testid="toggle-agreement" @click="toggle">{{ a.state === 'ended' ? 'Reactivate' : 'End' }}</Button>
                </div>
            </template>

            <RecordSection title="Term">
                <RecordField v-model="form.valid_from" label="Valid from" type="date" :readonly="!canEdit" :error="form.errors.valid_from" />
                <RecordField v-model="form.valid_to" label="Valid to" type="date" :readonly="!canEdit" :error="form.errors.valid_to" />
                <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
            </RecordSection>
            <RecordSection title="Price rule">
                <RecordField :model-value="a.vendor ?? ''" label="Vendor" readonly />
                <RecordField :model-value="a.item" label="Item" readonly />
                <RecordField :model-value="types[a.type]" label="Type" readonly />
                <RecordField :model-value="a.summary" label="Rule" readonly hint="The rule is fixed once signed. End this agreement and make a new one to change it." />
                <RecordField v-if="a.base_price" :model-value="formatMoney(Number(a.base_price))" label="Normal price" readonly />
            </RecordSection>
        </RecordSheet>

        <Dialog v-model:open="checking">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Price check, {{ a.number }}</DialogTitle><DialogDescription>How a purchase order line would be priced under this agreement.</DialogDescription></DialogHeader>
                <FormField label="Quantity" for="ag-q"><Input id="ag-q" v-model="qty" type="number" min="0" step="0.0001" @input="check" /></FormField>
                <div v-if="result" class="grid gap-2 text-sm" data-testid="price-check">
                    <div class="flex justify-between rounded-xl bg-muted/50 p-3"><span>Unit price</span><b>{{ formatMoney(Number(result.unit_price)) }}</b></div>
                    <div v-if="Number(result.free_quantity) > 0" class="flex justify-between rounded-xl bg-muted/50 p-3"><span>Free goods</span><b>{{ Number(result.free_quantity) }}</b></div>
                    <div class="flex justify-between rounded-xl bg-muted/50 p-3"><span>Line total</span><b>{{ formatMoney(Number(result.total)) }}</b></div>
                    <div class="flex justify-between rounded-xl bg-[#F3E1E6] p-3 dark:bg-[#4a3139]"><span>You save</span><b>{{ formatMoney(Number(result.saving)) }}</b></div>
                    <p v-if="result.note" class="text-muted-foreground">{{ result.note }}</p>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
