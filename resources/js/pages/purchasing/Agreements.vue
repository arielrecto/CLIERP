<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarClock, FileSignature, Plus, Users } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Agreement = { id: number; number: string; vendor: string | null; item: string; type: string; base_price: string | null; valid_from: string; valid_to: string; state: string; summary: string; notes: string | null };
const props = defineProps<{
    filters: { type: string | null }; types: Record<string, string>; agreements: Agreement[]; kpis: { in_force: number; expiring: number; vendors: number };
}>();
const { can } = usePermissions();
const typeFilter = ref(props.filters.type ?? '');
const filter = () => router.get('/purchasing/agreements', { type: typeFilter.value || undefined }, { preserveState: true, replace: true });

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
</script>

<template>
    <Head title="Purchase agreements" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase agreements" description="Negotiated prices with a vendor. When a purchase order line has no price typed, the lowest agreed price in force fills it in.">
            <Button v-if="can('purchasing.agreements.manage')" as-child><Link href="/purchasing/agreements/create" data-testid="new-agreement"><Plus /> New agreement</Link></Button>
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
