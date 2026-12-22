<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { reactive, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormDialog } from '@/composables/useFormDialog';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney, label } from '@/lib/format';

type Code = { id: number; code: string; name: string; kind: string; rate: number; atc: string | null; applies_to: string; account_code: string | null; is_active: boolean };

const props = defineProps<{ codes: Code[]; kinds: string[]; appliesTo: string[]; accounts: { code: string; name: string }[] }>();
const { can } = usePermissions();

const { open, editing, form, openForm, submit } = useFormDialog<Code, Record<string, any>>(
    { create: '/tax/codes', update: (c) => `/tax/codes/${c.id}` },
    (c) => ({
        code: c?.code ?? '', name: c?.name ?? '', kind: c?.kind ?? 'vat', rate: c?.rate ?? 12, atc: c?.atc ?? '',
        applies_to: c?.applies_to ?? 'both', account_code: c?.account_code ?? '', is_active: c?.is_active ?? true,
    }),
);
// label() would print "Ewt" and "Vat"; tax people expect the acronyms.
const kindLabel = (k: string) => ({ vat: 'VAT', ewt: 'Withholding (EWT)', zero_rated: 'Zero-rated', exempt: 'Exempt', percentage: 'Percentage tax' })[k] ?? label(k);
const flat = () => form.kind === 'zero_rated' || form.kind === 'exempt';
const accountOptions = () => [{ value: '', label: 'None' }, ...props.accounts.map((a) => ({ value: a.code, label: `${a.code} · ${a.name}` }))];

// The VAT calculator asks the server, so the rounding rule lives in one place (TaxCalculator).
const calc = reactive({ amount: '1120', rate: '12', basis: 'inclusive', ewt: '' });
const result = ref<{ exclusive: string; tax: string; inclusive: string; withholding?: string } | null>(null);
const calcError = ref('');
async function calculate() {
    calcError.value = '';
    const q = new URLSearchParams({ amount: calc.amount, rate: calc.rate, basis: calc.basis });
    if (calc.ewt !== '') q.set('ewt_rate', calc.ewt);
    const res = await fetch(`/tax/calculate?${q}`, { headers: { Accept: 'application/json' } });
    if (!res.ok) {
        result.value = null;
        calcError.value = 'Enter a valid amount and rate.';
        return;
    }
    result.value = await res.json();
}
const peso = (v: string) => formatMoney(Number(v));
</script>

<template>
    <Head title="Tax codes" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Tax codes" description="VAT, zero-rated, exempt, percentage tax and expanded withholding. Rates are copied onto each document line, so changing a rate here never alters past documents.">
            <Button v-if="can('tax.codes.configure')" data-testid="new-tax-code" @click="openForm(null)"><Plus /> New tax code</Button>
        </PageHeader>

        <p class="rounded-xl bg-accent p-3 text-sm" role="note">Only VAT, zero-rated and exempt are pre-filled. Add percentage tax and withholding codes with the rates and ATCs your accountant confirms against current BIR rules.</p>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[720px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Code</th><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Kind</th><th class="p-3 text-right font-medium">Rate</th><th class="p-3 font-medium">ATC</th><th class="p-3 font-medium">Applies to</th><th class="p-3 font-medium">Account</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="c in codes" :key="c.id" class="border-b last:border-0" :data-testid="`tax-${c.code}`">
                        <td class="p-3 font-mono">{{ c.code }}</td><td class="p-3 font-medium">{{ c.name }}</td><td class="p-3">{{ kindLabel(c.kind) }}</td>
                        <td class="p-3 text-right tabular-nums">{{ c.rate }}%</td><td class="p-3 font-mono">{{ c.atc ?? '—' }}</td><td class="p-3">{{ label(c.applies_to) }}</td>
                        <td class="p-3 font-mono">{{ c.account_code ?? '—' }}</td>
                        <td class="p-3"><StatusPill :status="c.is_active ? 'active' : 'inactive'" /></td>
                        <td class="p-3 text-right"><Button v-if="can('tax.codes.configure')" variant="outline" size="sm" @click="openForm(c)">Edit</Button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <section class="grid gap-3 rounded-2xl border bg-card p-5" aria-labelledby="calc-title">
            <h2 id="calc-title" class="text-lg font-semibold">VAT calculator</h2>
            <form class="grid items-end gap-3 sm:grid-cols-5" @submit.prevent="calculate">
                <FormField label="Amount (₱)" for="calc-amount"><Input id="calc-amount" v-model="calc.amount" type="number" min="0" step="0.01" /></FormField>
                <FormField label="VAT rate %" for="calc-rate"><Input id="calc-rate" v-model="calc.rate" type="number" min="0" max="100" step="0.01" /></FormField>
                <FormField label="Amount is" for="calc-basis"><NativeSelect id="calc-basis" v-model="calc.basis" :options="[{ value: 'inclusive', label: 'VAT-inclusive' }, { value: 'exclusive', label: 'VAT-exclusive' }]" /></FormField>
                <FormField label="Withholding % (optional)" for="calc-ewt"><Input id="calc-ewt" v-model="calc.ewt" type="number" min="0" max="100" step="0.01" /></FormField>
                <Button type="submit" data-testid="calculate">Calculate</Button>
            </form>
            <p v-if="calcError" class="text-sm text-red-600">{{ calcError }}</p>
            <dl v-if="result" class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-4" data-testid="calc-result">
                <div><dt class="text-muted-foreground">VAT-exclusive</dt><dd class="text-lg font-semibold" data-testid="calc-exclusive">{{ peso(result.exclusive) }}</dd></div>
                <div><dt class="text-muted-foreground">VAT</dt><dd class="text-lg font-semibold" data-testid="calc-tax">{{ peso(result.tax) }}</dd></div>
                <div><dt class="text-muted-foreground">VAT-inclusive</dt><dd class="text-lg font-semibold">{{ peso(result.inclusive) }}</dd></div>
                <div v-if="result.withholding !== undefined"><dt class="text-muted-foreground">Withholding (on exclusive)</dt><dd class="text-lg font-semibold">{{ peso(result.withholding) }}</dd></div>
            </dl>
        </section>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit tax code' : 'New tax code' }}</DialogTitle>
                    <DialogDescription>Withholding codes need an ATC such as WC010. Zero-rated and exempt codes always have a 0% rate.</DialogDescription>
                </DialogHeader>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Code" for="x-code" :error="form.errors.code"><Input id="x-code" v-model="form.code" required /></FormField>
                    <FormField label="Kind" for="x-kind" :error="form.errors.kind"><NativeSelect id="x-kind" v-model="form.kind" :options="kinds.map((v) => ({ value: v, label: kindLabel(v) }))" /></FormField>
                    <FormField label="Name" for="x-name" :error="form.errors.name" class="sm:col-span-2"><Input id="x-name" v-model="form.name" required /></FormField>
                    <FormField v-if="!flat()" label="Rate %" for="x-rate" :error="form.errors.rate"><Input id="x-rate" v-model="form.rate" type="number" min="0" max="100" step="0.0001" /></FormField>
                    <FormField v-if="form.kind === 'ewt'" label="ATC" for="x-atc" :error="form.errors.atc"><Input id="x-atc" v-model="form.atc" placeholder="WC010" /></FormField>
                    <FormField label="Applies to" for="x-app" :error="form.errors.applies_to"><NativeSelect id="x-app" v-model="form.applies_to" :options="appliesTo.map((v) => ({ value: v, label: label(v) }))" /></FormField>
                    <FormField label="Posts to account" for="x-acct" :error="form.errors.account_code"><NativeSelect id="x-acct" v-model="form.account_code" :options="accountOptions()" /></FormField>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-primary"> Active</label>
                    <DialogFooter class="sm:col-span-2"><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-tax-code">Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
