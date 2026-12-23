<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, FileSignature, Plus, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Agreement = { id: number; number: string; vendor: string | null; item: string; type: string; base_price: string | null; valid_from: string; valid_to: string; state: string; summary: string; notes: string | null };
const props = defineProps<{
    filters: { type: string | null }; types: Record<string, string>; agreements: Agreement[]; kpis: { in_force: number; expiring: number; vendors: number };
    vendors: { id: number; name: string }[]; products: { id: number; sku: string; name: string }[]; today: string;
}>();
const { can } = usePermissions();
const typeFilter = ref(props.filters.type ?? '');
const filter = () => router.get('/purchasing/agreements', { type: typeFilter.value || undefined }, { preserveState: true, replace: true });

const open = ref(false);
const form = useForm({ vendor_id: '', product_id: '', type: 'volume', base_price: '', valid_from: props.today, valid_to: '', notes: '', rule: { min: '', pct: '', price: '', buy: '', get: '', days: '', threshold: '', } as Record<string, string> });
const tiers = ref<{ min: string; price: string }[]>([{ min: '', price: '' }]);
const needsItem = computed(() => form.type !== 'rebate');
function openForm() { tiers.value = [{ min: '', price: '' }]; form.reset(); form.clearErrors(); form.valid_from = props.today; open.value = true; }
function save() {
    form.transform((d) => ({ ...d, rule: d.type === 'tiered' ? { tiers: tiers.value } : d.rule, product_id: d.product_id || null, base_price: d.base_price || null, notes: d.notes || null })).post('/purchasing/agreements', { preserveScroll: true, onSuccess: () => (open.value = false) });
}
const toggle = (a: Agreement) => router.post(`/purchasing/agreements/${a.id}/toggle`, {}, { preserveScroll: true });

const checking = ref<Agreement | null>(null);
const qty = ref('100');
const result = ref<{ unit_price: string; free_quantity: string; total: string; saving: string; note: string | null } | null>(null);
async function check() {
    if (!checking.value || !qty.value) return;
    const r = await fetch(`/purchasing/agreements/${checking.value.id}/check?quantity=${encodeURIComponent(qty.value)}`, { headers: { Accept: 'application/json' } });
    result.value = r.ok ? await r.json() : null;
}
function openCheck(a: Agreement) { checking.value = a; result.value = null; void check(); }
const ruleError = computed(() => form.errors.type ?? form.errors.rule);
</script>

<template>
    <Head title="Purchase agreements" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase agreements" description="Negotiated prices with a vendor. When a purchase order line has no price typed, the lowest agreed price in force fills it in.">
            <Button v-if="can('purchasing.agreements.manage')" data-testid="new-agreement" @click="openForm"><Plus /> New agreement</Button>
        </PageHeader>
        <KpiRow>
            <KpiCard :value="String(kpis.in_force)" label="Agreements in force" :icon="FileSignature" tone="pink" />
            <KpiCard :value="String(kpis.expiring)" label="Expiring in 30 days" :note="kpis.expiring ? 'Renew or let lapse' : undefined" :warn="kpis.expiring > 0" :icon="CalendarClock" />
            <KpiCard :value="String(kpis.vendors)" label="Vendors with an agreement" :icon="Users" tone="pink" />
        </KpiRow>
        <SectionCard title="Vendor price agreements">
            <div class="mb-3 flex gap-2"><NativeSelect v-model="typeFilter" aria-label="Type" class="w-56" :options="[{ value: '', label: 'All types' }, ...Object.entries(types).map(([k, v]) => ({ value: k, label: v }))]" /><Button variant="outline" @click="filter">Filter</Button></div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Agreement</th><th class="p-2 font-medium">Vendor</th><th class="p-2 font-medium">Item</th><th class="p-2 font-medium">Type and rule</th><th class="p-2 font-medium">Term</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                    <tbody>
                        <tr v-for="a in agreements" :key="a.id" class="border-b last:border-0" :data-testid="`ag-${a.number}`">
                            <td class="p-2 font-mono"><Link :href="`/purchasing/agreements/${a.id}`" class="hover:underline" data-testid="agreement-link">{{ a.number }}</Link></td><td class="p-2">{{ a.vendor }}</td>
                            <td class="p-2">{{ a.item }}<span v-if="a.base_price" class="block text-xs text-muted-foreground">Normal {{ formatMoney(Number(a.base_price)) }}</span></td>
                            <td class="p-2"><b>{{ types[a.type] }}</b><span class="block text-xs text-muted-foreground">{{ a.summary }}</span></td>
                            <td class="p-2 whitespace-nowrap">{{ a.valid_from }} → {{ a.valid_to }}</td><td class="p-2"><StatusPill :status="a.state" /></td>
                            <td class="p-2"><div class="flex justify-end gap-2">
                                <Button v-if="a.base_price" size="sm" variant="outline" @click="openCheck(a)">Price check</Button>
                                <Button v-if="can('purchasing.agreements.manage')" size="sm" variant="ghost" @click="toggle(a)">{{ a.state === 'ended' ? 'Reactivate' : 'End' }}</Button>
                            </div></td>
                        </tr>
                        <tr v-if="!agreements.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No agreements yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>New purchase agreement</DialogTitle><DialogDescription>One price rule with one vendor, for one item (a rebate may cover everything).</DialogDescription></DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                    <FormField label="Vendor" for="ag-vendor" :error="form.errors.vendor_id"><NativeSelect id="ag-vendor" v-model="form.vendor_id" :options="[{ value: '', label: 'Choose…' }, ...vendors.map((v) => ({ value: String(v.id), label: v.name }))]" /></FormField>
                    <FormField label="Type" for="ag-type"><NativeSelect id="ag-type" v-model="form.type" :options="Object.entries(types).map(([k, v]) => ({ value: k, label: v }))" /></FormField>
                    <FormField label="Item" for="ag-item" :error="form.errors.product_id"><NativeSelect id="ag-item" v-model="form.product_id" :options="[{ value: '', label: needsItem ? 'Choose…' : 'All items' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" /></FormField>
                    <FormField v-if="needsItem" label="Normal price (₱)" for="ag-base" :error="form.errors.base_price"><Input id="ag-base" v-model="form.base_price" type="number" min="0" step="0.0001" /></FormField>
                    <template v-if="form.type === 'volume'">
                        <FormField label="From quantity" for="ag-min"><Input id="ag-min" v-model="form.rule.min" type="number" min="0" step="0.0001" /></FormField>
                        <FormField label="Discount %" for="ag-pct"><Input id="ag-pct" v-model="form.rule.pct" type="number" min="0" max="100" step="0.01" /></FormField>
                    </template>
                    <FormField v-if="form.type === 'fixed'" label="Fixed price (₱)" for="ag-fixed"><Input id="ag-fixed" v-model="form.rule.price" type="number" min="0" step="0.0001" /></FormField>
                    <template v-if="form.type === 'free_goods'">
                        <FormField label="Buy" for="ag-buy"><Input id="ag-buy" v-model="form.rule.buy" type="number" min="0" step="0.0001" /></FormField>
                        <FormField label="Get free" for="ag-get"><Input id="ag-get" v-model="form.rule.get" type="number" min="0" step="0.0001" /></FormField>
                    </template>
                    <template v-if="form.type === 'payment_discount'">
                        <FormField label="Extra discount %" for="ag-ppct"><Input id="ag-ppct" v-model="form.rule.pct" type="number" min="0" max="100" step="0.01" /></FormField>
                        <FormField label="If paid within (days)" for="ag-days"><Input id="ag-days" v-model="form.rule.days" type="number" min="0" step="1" /></FormField>
                    </template>
                    <template v-if="form.type === 'rebate'">
                        <FormField label="Rebate %" for="ag-rpct"><Input id="ag-rpct" v-model="form.rule.pct" type="number" min="0" max="100" step="0.01" /></FormField>
                        <FormField label="Yearly purchases over (₱)" for="ag-thr"><Input id="ag-thr" v-model="form.rule.threshold" type="number" min="0" step="0.01" /></FormField>
                    </template>
                    <div v-if="form.type === 'tiered'" class="grid gap-2 sm:col-span-2">
                        <div v-for="(t, i) in tiers" :key="i" class="grid grid-cols-[1fr_1fr_auto] gap-2">
                            <Input v-model="t.min" type="number" min="0" step="0.0001" placeholder="From quantity" :aria-label="`Tier ${i + 1} from`" />
                            <Input v-model="t.price" type="number" min="0" step="0.0001" placeholder="Price (₱)" :aria-label="`Tier ${i + 1} price`" />
                            <Button type="button" variant="ghost" size="sm" :disabled="tiers.length <= 1" @click="tiers.splice(i, 1)">Remove</Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="w-fit" @click="tiers.push({ min: '', price: '' })"><Plus /> Add tier</Button>
                    </div>
                    <FormField label="Valid from" for="ag-from" :error="form.errors.valid_from"><Input id="ag-from" v-model="form.valid_from" type="date" required /></FormField>
                    <FormField label="Valid to" for="ag-to" :error="form.errors.valid_to"><Input id="ag-to" v-model="form.valid_to" type="date" required /></FormField>
                    <p v-if="ruleError" class="text-sm text-red-600 sm:col-span-2" role="alert">{{ ruleError }}</p>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-agreement">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!checking" @update:open="(v) => !v && (checking = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Price check, {{ checking?.number }}</DialogTitle><DialogDescription>How a purchase order line would be priced under this agreement.</DialogDescription></DialogHeader>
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
