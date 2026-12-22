<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Asset = { id: number; number: string; name: string; category: string; purchased: string; cost: string; salvage: string; life: number | null; accumulated: string; book: string; status: string; monthly: string | null; serial: string | null };
type Category = { id: number; name: string; asset_account: string; accumulated_account: string | null; expense_account: string | null; life_months: number | null; depreciable: boolean };
const props = defineProps<{ assets: Asset[]; totals: { cost: string; accumulated: string; book: string }; categories: Category[]; accounts: { code: string; name: string }[]; today: string }>();
const { can } = usePermissions();
const money = (v: string | number) => formatMoney(Number(v));
const accountOptions = (blank: string) => [{ value: '', label: blank }, ...props.accounts.map((a) => ({ value: a.code, label: `${a.code} · ${a.name}` }))];

const open = ref(false);
const form = useForm({ name: '', asset_category_id: String(props.categories[0]?.id ?? ''), purchase_date: props.today, cost: '', salvage_value: '', life_months: '', serial_no: '', credit_account: '' });
const save = () => form.transform((d) => ({ ...d, salvage_value: d.salvage_value || null, life_months: d.life_months || null, serial_no: d.serial_no || null, credit_account: d.credit_account || null }))
    .post('/accounting/assets', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset('name', 'cost', 'salvage_value', 'life_months', 'serial_no'); } });

const run = useForm({ through: props.today });
const depreciate = () => run.post('/accounting/assets/depreciate', { preserveScroll: true });

const catOpen = ref(false);
const cat = useForm({ name: '', asset_account: '', accumulated_account: '', expense_account: '72530', life_months: '', depreciable: true });
const saveCat = () => cat.transform((d) => ({ ...d, accumulated_account: d.depreciable ? d.accumulated_account || null : null, expense_account: d.depreciable ? d.expense_account || null : null, life_months: d.life_months || null }))
    .post('/accounting/assets/categories', { preserveScroll: true, onSuccess: () => { catOpen.value = false; cat.reset(); } });
</script>

<template>
    <Head title="Fixed assets" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Fixed assets" description="Straight-line depreciation: (cost − salvage) ÷ life in months, starting in the month of purchase. Land is not depreciated.">
            <Button v-if="can('accounting.assets.manage')" variant="outline" data-testid="new-category" @click="catOpen = true">New category</Button>
            <Button v-if="can('accounting.assets.manage')" data-testid="new-asset" @click="open = true"><Plus /> Register an asset</Button>
        </PageHeader>

        <form v-if="can('accounting.assets.manage')" class="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4" @submit.prevent="depreciate">
            <FormField label="Depreciate through" for="dep-through" :error="run.errors.through"><Input id="dep-through" v-model="run.through" type="date" /></FormField>
            <Button type="submit" :disabled="run.processing" data-testid="run-depreciation">Run depreciation</Button>
            <p class="pb-2 text-sm text-muted-foreground">Posts one journal per month not yet run. Running it twice does nothing the second time.</p>
        </form>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Asset</th><th class="p-3">Category</th><th class="p-3">Purchased</th><th class="p-3 text-right">Cost</th><th class="p-3 text-right">Per month</th><th class="p-3 text-right">Accumulated</th><th class="p-3 text-right">Book value</th><th class="p-3">Status</th></tr></thead>
                <tbody>
                    <tr v-for="a in assets" :key="a.id" class="border-t" :data-testid="`asset-${a.number}`">
                        <td class="p-3 font-medium">{{ a.number }} · {{ a.name }}</td><td class="p-3">{{ a.category }}</td><td class="p-3">{{ a.purchased }}</td>
                        <td class="p-3 text-right tabular-nums">{{ money(a.cost) }}</td><td class="p-3 text-right tabular-nums">{{ a.monthly ? money(a.monthly) : '–' }}</td>
                        <td class="p-3 text-right tabular-nums">{{ money(a.accumulated) }}</td><td class="p-3 text-right tabular-nums" :data-testid="`book-${a.number}`">{{ money(a.book) }}</td><td class="p-3"><StatusPill :status="a.status" /></td>
                    </tr>
                    <tr v-if="!assets.length"><td colspan="8" class="p-6 text-center text-muted-foreground">No fixed assets registered yet.</td></tr>
                </tbody>
                <tfoot v-if="assets.length"><tr class="border-t font-semibold"><td class="p-3" colspan="3">Total</td><td class="p-3 text-right tabular-nums">{{ money(totals.cost) }}</td><td /><td class="p-3 text-right tabular-nums">{{ money(totals.accumulated) }}</td><td class="p-3 text-right tabular-nums">{{ money(totals.book) }}</td><td /></tr></tfoot>
            </table>
        </div>

        <section class="grid gap-2" aria-labelledby="cats-title">
            <h2 id="cats-title" class="font-heading text-base font-semibold">Categories and their ledger accounts</h2>
            <ul class="grid gap-1 text-sm"><li v-for="c in categories" :key="c.id" class="flex flex-wrap justify-between gap-2 rounded-xl border bg-card px-4 py-2"><span>{{ c.name }}<template v-if="c.life_months"> · {{ c.life_months }} months</template></span><span class="text-muted-foreground">{{ c.asset_account }}<template v-if="c.depreciable"> · accumulated {{ c.accumulated_account }} · expense {{ c.expense_account }}</template><template v-else> · not depreciated</template></span></li></ul>
            <p class="text-xs text-muted-foreground">Starting lives are common suggestions. Confirm them with your accountant.</p>
        </section>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>Register an asset</DialogTitle><DialogDescription>Choose an account to credit and the purchase is booked too. Leave it blank if it is already in the ledger.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Name" for="a-name" :error="form.errors.name"><Input id="a-name" v-model="form.name" required /></FormField>
                    <FormField label="Category" for="a-cat" :error="form.errors.asset_category_id"><NativeSelect id="a-cat" v-model="form.asset_category_id" :options="categories.map((c) => ({ value: String(c.id), label: c.name }))" /></FormField>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Purchase date" for="a-date"><Input id="a-date" v-model="form.purchase_date" type="date" required /></FormField>
                        <FormField label="Cost" for="a-cost" :error="form.errors.cost"><Input id="a-cost" v-model="form.cost" type="number" step="0.01" min="0" required /></FormField>
                        <FormField label="Salvage value" for="a-salv"><Input id="a-salv" v-model="form.salvage_value" type="number" step="0.01" min="0" /></FormField>
                        <FormField label="Life in months" for="a-life" :error="form.errors.life_months"><Input id="a-life" v-model="form.life_months" type="number" min="1" placeholder="Category default" /></FormField>
                    </div>
                    <FormField label="Serial number" for="a-serial"><Input id="a-serial" v-model="form.serial_no" /></FormField>
                    <FormField label="Credit account (to book the purchase)" for="a-credit" :error="form.errors.credit_account"><NativeSelect id="a-credit" v-model="form.credit_account" :options="accountOptions('Do not post a purchase journal')" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-asset">Register</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="catOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>New asset category</DialogTitle><DialogDescription>Pick the ledger accounts this kind of asset uses.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveCat">
                    <FormField label="Name" for="c-name" :error="cat.errors.name"><Input id="c-name" v-model="cat.name" required /></FormField>
                    <FormField label="Asset account" for="c-asset" :error="cat.errors.asset_account"><NativeSelect id="c-asset" v-model="cat.asset_account" :options="accountOptions('Choose…')" /></FormField>
                    <label class="flex items-center gap-2 text-sm"><input v-model="cat.depreciable" type="checkbox" /> Depreciated</label>
                    <template v-if="cat.depreciable">
                        <FormField label="Accumulated depreciation account" for="c-acc" :error="cat.errors.accumulated_account"><NativeSelect id="c-acc" v-model="cat.accumulated_account" :options="accountOptions('Choose…')" /></FormField>
                        <FormField label="Depreciation expense account" for="c-exp" :error="cat.errors.expense_account"><NativeSelect id="c-exp" v-model="cat.expense_account" :options="accountOptions('Choose…')" /></FormField>
                        <FormField label="Default life in months" for="c-life"><Input id="c-life" v-model="cat.life_months" type="number" min="1" /></FormField>
                    </template>
                    <DialogFooter><Button type="button" variant="outline" @click="catOpen = false">Cancel</Button><Button type="submit" :disabled="cat.processing" data-testid="save-category">Create category</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
