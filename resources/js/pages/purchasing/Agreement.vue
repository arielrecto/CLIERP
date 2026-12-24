<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, FileSignature, Plus, Store } from '@lucide/vue';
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
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney } from '@/lib/format';

type Agreement = { id: number; number: string; vendor: string | null; vendor_id: number; item: string; type: string; base_price: string | null; valid_from: string; valid_to: string; state: string; notes: string | null; summary: string };
const props = defineProps<{
    agreement: Agreement | null; types: Record<string, string>;
    vendors?: { id: number; name: string }[]; products?: { id: number; sku: string; name: string }[]; today?: string;
}>();
const isNew = computed(() => props.agreement === null);
const BLANK: Agreement = { id: 0, number: '', vendor: null, vendor_id: 0, item: '', type: 'volume', base_price: null, valid_from: props.today ?? '', valid_to: '', state: 'active', notes: null, summary: '' };
const { can } = usePermissions();
const a = computed(() => props.agreement ?? BLANK);
const canEdit = computed(() => can('purchasing.agreements.manage'));
const tabs = [{ key: 'details', label: 'Details' }];
const tab = ref('details');

const fields = () => ({
    vendor_id: '', product_id: '', type: 'volume', base_price: '', valid_from: a.value.valid_from, valid_to: a.value.valid_to, notes: a.value.notes ?? '',
    rule: { min: '', pct: '', price: '', buy: '', get: '', days: '', threshold: '' } as Record<string, string>,
});
const form = useRecordForm(() => a.value.id, fields);
const tiers = ref<{ min: string; price: string }[]>([{ min: '', price: '' }]);
const needsItem = computed(() => form.type !== 'rebate');
const ruleError = computed(() => form.errors.type ?? form.errors.rule);
form.transform((d) => isNew.value
    ? { ...d, rule: d.type === 'tiered' ? { tiers: tiers.value } : d.rule, product_id: d.product_id || null, base_price: d.base_price || null, notes: d.notes || null }
    : { valid_from: d.valid_from, valid_to: d.valid_to, notes: d.notes || null });
const save = () => isNew.value
    ? form.post('/purchasing/agreements')
    : form.put(`/purchasing/agreements/${a.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/purchasing/agreements'); return; } form.reset(); form.clearErrors(); };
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
    <Head :title="isNew ? 'New purchase agreement' : a.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :history="isNew ? null : { type: 'purchase_agreement', id: a.id }" v-model:tab="tab" :title="isNew ? 'New purchase agreement' : a.number" :initials="isNew ? '+' : (a.vendor ?? 'AG').slice(0, 2)" tone="sage" :tabs="isNew ? [] : tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/agreements" class="underline">Agreements</Link> / {{ isNew ? 'New' : a.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="Store"><Link :href="`/contacts/${a.vendor_id}`" class="underline">{{ a.vendor }}</Link> · {{ a.item }}</RecordLine>
                <RecordLine :icon="FileSignature">{{ types[a.type] }}<template v-if="a.summary"> · {{ a.summary }}</template></RecordLine>
                <RecordLine :icon="CalendarDays">{{ a.valid_from }} → {{ a.valid_to }}</RecordLine>
            </template>
            <template v-if="!isNew" #status>
                <StatusPill :status="a.state" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="a.base_price" size="sm" variant="outline" data-testid="price-check-open" @click="openCheck">Price check</Button>
                    <Button v-if="canEdit" size="sm" variant="ghost" data-testid="toggle-agreement" @click="toggle">{{ a.state === 'ended' ? 'Reactivate' : 'End' }}</Button>
                </div>
            </template>

            <template v-if="isNew">
                <RecordSection title="Price rule">
                    <p class="text-sm text-muted-foreground">One price rule with one vendor, for one item (a rebate may cover everything).</p>
                    <RecordField v-model="form.vendor_id" label="Vendor" type="select" :options="[{ value: '', label: 'Choose a vendor…' }, ...(vendors ?? []).map((v) => ({ value: String(v.id), label: v.name }))]" :error="form.errors.vendor_id" />
                    <RecordField v-model="form.type" label="Type" type="select" :options="Object.entries(types).map(([k, v]) => ({ value: k, label: v }))" :error="form.errors.type" />
                    <RecordField v-model="form.product_id" label="Item" type="select" :options="[{ value: '', label: needsItem ? 'Choose an item…' : 'All items' }, ...(products ?? []).map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" :error="form.errors.product_id" />
                    <RecordField v-if="needsItem" v-model="form.base_price" label="Normal price (₱)" type="number" step="0.0001" :error="form.errors.base_price" />
                    <template v-if="form.type === 'volume'">
                        <RecordField v-model="form.rule.min" label="From quantity" type="number" step="0.0001" />
                        <RecordField v-model="form.rule.pct" label="Discount %" type="number" step="0.01" />
                    </template>
                    <RecordField v-if="form.type === 'fixed'" v-model="form.rule.price" label="Fixed price (₱)" type="number" step="0.0001" />
                    <template v-if="form.type === 'free_goods'">
                        <RecordField v-model="form.rule.buy" label="Buy" type="number" step="0.0001" />
                        <RecordField v-model="form.rule.get" label="Get free" type="number" step="0.0001" />
                    </template>
                    <template v-if="form.type === 'payment_discount'">
                        <RecordField v-model="form.rule.pct" label="Extra discount %" type="number" step="0.01" />
                        <RecordField v-model="form.rule.days" label="If paid within (days)" type="number" step="1" />
                    </template>
                    <template v-if="form.type === 'rebate'">
                        <RecordField v-model="form.rule.pct" label="Rebate %" type="number" step="0.01" />
                        <RecordField v-model="form.rule.threshold" label="Yearly purchases over (₱)" type="number" step="0.01" />
                    </template>
                    <div v-if="form.type === 'tiered'" class="grid gap-1.5 pt-1 [&_input]:h-8">
                        <div v-for="(t, i) in tiers" :key="i" class="grid grid-cols-[1fr_1fr_auto] gap-1.5">
                            <Input v-model="t.min" type="number" min="0" step="0.0001" placeholder="From quantity" :aria-label="`Tier ${i + 1} from`" />
                            <Input v-model="t.price" type="number" min="0" step="0.0001" placeholder="Price (₱)" :aria-label="`Tier ${i + 1} price`" />
                            <Button type="button" variant="ghost" size="sm" :disabled="tiers.length <= 1" @click="tiers.splice(i, 1)">Remove</Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="w-fit" @click="tiers.push({ min: '', price: '' })"><Plus /> Add tier</Button>
                    </div>
                    <p v-if="ruleError" class="text-sm text-destructive" role="alert">{{ ruleError }}</p>
                </RecordSection>
                <RecordSection title="Term">
                    <RecordField v-model="form.valid_from" label="Valid from" type="date" :error="form.errors.valid_from" />
                    <RecordField v-model="form.valid_to" label="Valid to" type="date" :error="form.errors.valid_to" />
                    <RecordField v-model="form.notes" label="Notes" :error="form.errors.notes" />
                </RecordSection>
            </template>

            <template v-else>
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
            </template>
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
