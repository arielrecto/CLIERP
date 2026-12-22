<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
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
import { formatMoney, label } from '@/lib/format';

type Rule = {
    id: number; name: string; kind: string; audience: string; customer_type: string | null; customer: string | null; product: string | null; rule: string; percent: string | null;
    fixed_price: string | null; min_quantity: string | null; buy: string | null; get: string | null; valid_from: string | null; valid_to: string | null; active: boolean; live: boolean;
};
const props = defineProps<{
    filters: { kind: string }; kinds: string[]; rules: Rule[]; kpis: { active: number; promos: number; deals: number }; ruleTypes: string[]; customerTypes: string[];
    customers: { id: number; name: string; type: string }[]; products: { id: number; sku: string; name: string; list_price: string; unit: string | null }[];
}>();
const { can } = usePermissions();
const kind = ref(props.filters.kind);
const run = () => router.get('/sales/pricing', kind.value ? { kind: kind.value } : {}, { preserveState: true, replace: true });
const n = (v: string | null) => Number(v ?? 0).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const deal = (r: Rule) => r.rule === 'percent' ? `${n(r.percent)}% off` : r.rule === 'volume' ? `${n(r.percent)}% off from ${n(r.min_quantity)}` : r.rule === 'fixed' ? `${formatMoney(Number(r.fixed_price))} each${r.min_quantity ? ` from ${n(r.min_quantity)}` : ''}` : `Buy ${n(r.buy)}, get ${n(r.get)} free`;
const who = (r: Rule) => (r.audience === 'all' ? 'Everyone' : r.audience === 'type' ? `${label(r.customer_type ?? '')} customers` : r.customer ?? '');

const open = ref(false);
const form = useForm({ name: '', kind: 'promo', audience: 'all', customer_type: 'member', contact_id: '', product_id: '', rule: 'percent', percent: '', fixed_price: '', min_quantity: '', buy_quantity: '', get_quantity: '', valid_from: '', valid_to: '' });
const save = () => form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v]))).post('/sales/pricing', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const toggle = (r: Rule) => router.post(`/sales/pricing/${r.id}/toggle`, {}, { preserveScroll: true });

// Price check: what would this customer pay for this item today?
const chk = ref({ contact_id: '', product_id: '', quantity: '1' });
const out = ref<{ list: string; unit: string; free: string; rule: string | null; saves: string; total: string } | null>(null);
watch(chk, async (v) => {
    if (!v.product_id || !(Number(v.quantity) > 0)) { out.value = null; return; }
    const q = new URLSearchParams({ product_id: v.product_id, quantity: v.quantity });
    if (v.contact_id) q.set('contact_id', v.contact_id);
    const res = await fetch(`/sales/pricing/check?${q}`, { headers: { Accept: 'application/json' } });
    out.value = res.ok ? await res.json() : null;
}, { deep: true });
</script>

<template>
    <Head title="Price lists and promos" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Price lists and promos" description="Each product's list price is set on the product. These rules change it for a type of customer, one customer, or everyone. When several fit, the lowest price wins and they never stack.">
            <Button v-if="can('sales.pricing.manage')" data-testid="new-rule" @click="open = true"><Plus /> New rule</Button>
        </PageHeader>
        <KpiRow>
            <KpiCard :value="String(kpis.active)" label="Rules in force today" tone="pink" />
            <KpiCard :value="String(kpis.promos)" label="Promos running" />
            <KpiCard :value="String(kpis.deals)" label="Customer deals" tone="pink" />
        </KpiRow>
        <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
            <SectionCard title="Price rules">
                <NativeSelect v-model="kind" aria-label="Kind" class="mb-3 w-52" :options="[{ value: '', label: 'All kinds' }, ...kinds.map((k) => ({ value: k, label: label(k) }))]" @update:model-value="run" />
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="border-b text-left text-muted-foreground"><tr><th class="py-2 pr-3 font-medium">Rule</th><th class="py-2 pr-3 font-medium">Deal</th><th class="py-2 pr-3 font-medium">Who and what</th><th class="py-2 pr-3 font-medium">Valid</th><th class="py-2 font-medium">Status</th></tr></thead>
                        <tbody>
                            <tr v-for="r in rules" :key="r.id" class="border-b last:border-0" :data-testid="`rule-${r.name}`">
                                <td class="py-2 pr-3"><b>{{ r.name }}</b><span class="block text-xs text-muted-foreground">{{ label(r.kind) }}</span></td>
                                <td class="py-2 pr-3">{{ deal(r) }}</td>
                                <td class="py-2 pr-3">{{ who(r) }}<span class="block text-xs text-muted-foreground">{{ r.product ?? 'All products' }}</span></td>
                                <td class="py-2 pr-3 text-xs">{{ r.valid_from ?? 'Open' }} to {{ r.valid_to ?? 'open' }}</td>
                                <td class="py-2"><StatusPill :status="r.live ? 'active' : 'inactive'" /><Button v-if="can('sales.pricing.manage')" size="sm" variant="ghost" @click="toggle(r)">{{ r.active ? 'Switch off' : 'Switch on' }}</Button></td>
                            </tr>
                            <tr v-if="!rules.length"><td colspan="5" class="py-6 text-center text-muted-foreground">No rules yet. Everyone pays the list price.</td></tr>
                        </tbody>
                    </table>
                </div>
            </SectionCard>
            <SectionCard title="Price check" subtitle="What this customer pays today">
                <div class="grid gap-3">
                    <FormField label="Customer" for="pc-c"><NativeSelect id="pc-c" v-model="chk.contact_id" :options="[{ value: '', label: 'Anyone' }, ...customers.map((c) => ({ value: String(c.id), label: c.name }))]" /></FormField>
                    <FormField label="Item" for="pc-p"><NativeSelect id="pc-p" v-model="chk.product_id" :options="[{ value: '', label: 'Choose an item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" /></FormField>
                    <FormField label="Quantity" for="pc-q"><Input id="pc-q" v-model="chk.quantity" type="number" min="0" step="1" /></FormField>
                    <dl v-if="out" class="grid gap-1 rounded-xl bg-muted/50 p-3 text-sm" data-testid="price-check">
                        <div class="flex justify-between"><dt>List price</dt><dd class="tabular-nums">{{ formatMoney(Number(out.list)) }}</dd></div>
                        <div class="flex justify-between"><dt>Rule applied</dt><dd>{{ out.rule ?? 'None, list price' }}</dd></div>
                        <div class="flex justify-between"><dt>Unit price</dt><dd class="tabular-nums">{{ formatMoney(Number(out.unit)) }}</dd></div>
                        <div v-if="Number(out.free) > 0" class="flex justify-between"><dt>Free units</dt><dd>{{ n(out.free) }}</dd></div>
                        <div class="flex justify-between border-t pt-1 font-medium"><dt>Line total</dt><dd class="tabular-nums">{{ formatMoney(Number(out.total)) }}</dd></div>
                        <div class="flex justify-between text-muted-foreground"><dt>Customer saves</dt><dd class="tabular-nums">{{ formatMoney(Number(out.saves)) }}</dd></div>
                    </dl>
                </div>
            </SectionCard>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader><DialogTitle>New price rule</DialogTitle><DialogDescription>Quantities are in the item's sales unit.</DialogDescription></DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                    <FormField label="Name" for="r-name" :error="form.errors.name" class="sm:col-span-2"><Input id="r-name" v-model="form.name" required /></FormField>
                    <FormField label="Kind" for="r-kind"><NativeSelect id="r-kind" v-model="form.kind" :options="kinds.map((k) => ({ value: k, label: label(k) }))" /></FormField>
                    <FormField label="Applies to" for="r-aud"><NativeSelect id="r-aud" v-model="form.audience" :options="[{ value: 'all', label: 'Everyone' }, { value: 'type', label: 'A customer type' }, { value: 'customer', label: 'One customer' }]" /></FormField>
                    <FormField v-if="form.audience === 'type'" label="Customer type" for="r-type" :error="form.errors.customer_type"><NativeSelect id="r-type" v-model="form.customer_type" :options="customerTypes.map((t) => ({ value: t, label: label(t) }))" /></FormField>
                    <FormField v-if="form.audience === 'customer'" label="Customer" for="r-cust" :error="form.errors.contact_id"><NativeSelect id="r-cust" v-model="form.contact_id" :options="[{ value: '', label: 'Choose…' }, ...customers.map((c) => ({ value: String(c.id), label: c.name }))]" /></FormField>
                    <FormField label="Item" for="r-prod" :error="form.errors.product_id"><NativeSelect id="r-prod" v-model="form.product_id" :options="[{ value: '', label: 'All items' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" /></FormField>
                    <FormField label="Rule" for="r-rule"><NativeSelect id="r-rule" v-model="form.rule" :options="[{ value: 'percent', label: 'Percent off' }, { value: 'volume', label: 'Volume discount' }, { value: 'fixed', label: 'Fixed price' }, { value: 'free_goods', label: 'Free goods' }]" /></FormField>
                    <FormField v-if="['percent', 'volume'].includes(form.rule)" label="Percent off" for="r-pct" :error="form.errors.percent"><Input id="r-pct" v-model="form.percent" type="number" min="0" step="0.01" /></FormField>
                    <FormField v-if="form.rule === 'fixed'" label="Price each" for="r-fix" :error="form.errors.fixed_price"><Input id="r-fix" v-model="form.fixed_price" type="number" min="0" step="0.01" /></FormField>
                    <FormField v-if="['volume', 'fixed'].includes(form.rule)" :label="form.rule === 'fixed' ? 'From quantity (optional)' : 'From quantity'" for="r-min" :error="form.errors.min_quantity"><Input id="r-min" v-model="form.min_quantity" type="number" min="0" step="1" /></FormField>
                    <template v-if="form.rule === 'free_goods'">
                        <FormField label="Buy" for="r-buy" :error="form.errors.buy_quantity"><Input id="r-buy" v-model="form.buy_quantity" type="number" min="0" step="1" /></FormField>
                        <FormField label="Get free" for="r-get" :error="form.errors.get_quantity"><Input id="r-get" v-model="form.get_quantity" type="number" min="0" step="1" /></FormField>
                    </template>
                    <FormField label="Valid from" for="r-from"><Input id="r-from" v-model="form.valid_from" type="date" /></FormField>
                    <FormField label="Valid to" for="r-to" :error="form.errors.valid_to"><Input id="r-to" v-model="form.valid_to" type="date" /></FormField>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-rule">Save rule</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
