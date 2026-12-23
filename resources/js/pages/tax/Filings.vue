<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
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
import { formatMoney, label } from '@/lib/format';

type Filing = { id: number; form: string; from: string; to: string; due: string | null; status: string; amount: string | null; reference: string | null; filed_on: string | null; notes: string | null; next: string[]; overdue: boolean };
const props = defineProps<{ filters: { status: string }; forms: string[]; statuses: string[]; filings: Filing[]; today: string }>();
const { can } = usePermissions();
const status = ref(props.filters.status);
const run = () => router.get('/tax/filings', status.value ? { status: status.value } : {}, { preserveState: true, replace: true });

const open = ref(false);
const form = useForm({ form: props.forms[0], period_start: props.today, period_end: props.today, due_date: '', amount: '', notes: '' });
const save = () => form.transform((d) => ({ ...d, due_date: d.due_date || null, amount: d.amount || null, notes: d.notes || null })).post('/tax/filings', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });

const moving = ref<{ filing: Filing; to: string } | null>(null);
const move = useForm({ status: '', reference: '', filed_on: props.today, amount: '' });
const go = (f: Filing, to: string) => {
    if (to === 'filed') {
        moving.value = { filing: f, to };
        move.reset();
        move.status = to;
        move.amount = f.amount ?? '';
        return;
    }
    router.post(`/tax/filings/${f.id}/move`, { status: to }, { preserveScroll: true });
};
const saveMove = () => {
    if (!moving.value) return;
    move.transform((d) => ({ ...d, reference: d.reference || null, amount: d.amount || null })).post(`/tax/filings/${moving.value.filing.id}/move`, { preserveScroll: true, onSuccess: () => { moving.value = null; } });
};
</script>

<template>
    <Head title="BIR filings" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="BIR filings" description="Track each return from draft to paid. Enter the due date from your BIR calendar; this page does not work it out for you.">
            <Button v-if="can('tax.filings.manage')" data-testid="new-filing" @click="open = true"><Plus /> Track a filing</Button>
        </PageHeader>
        <NativeSelect v-model="status" aria-label="Status" class="w-52" :options="[{ value: '', label: 'All statuses' }, ...statuses.map((s) => ({ value: s, label: label(s) }))]" @update:model-value="run" />

        <div class="grid gap-3">
            <article v-for="f in filings" :key="f.id" class="min-w-0 rounded-2xl border bg-card p-4" :data-testid="`filing-${f.id}`">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h3 class="font-heading text-base font-semibold">{{ f.form }} <span class="font-normal text-muted-foreground">· {{ f.from }} to {{ f.to }}</span></h3>
                        <p class="text-sm text-muted-foreground">{{ f.due ? `Due ${f.due}` : 'No due date set' }}<span v-if="f.overdue" class="text-destructive"> · overdue</span><template v-if="f.reference"> · Ref {{ f.reference }}</template><template v-if="f.amount"> · {{ formatMoney(Number(f.amount)) }}</template></p></div>
                    <StatusPill :status="f.status" />
                </div>
                <div v-if="can('tax.filings.manage') && f.next.length" class="mt-3 flex flex-wrap gap-2">
                    <Button v-for="n in f.next" :key="n" size="sm" variant="outline" :data-testid="`move-${f.id}-${n}`" @click="go(f, n)">Mark {{ label(n).toLowerCase() }}</Button>
                </div>
            </article>
            <p v-if="!filings.length" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">No filings tracked yet.</p>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Track a filing</DialogTitle><DialogDescription>Add a form and the period it covers.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Form" for="f-form" :error="form.errors.form"><NativeSelect id="f-form" v-model="form.form" :options="forms.map((x) => ({ value: x, label: x }))" /></FormField>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Period start" for="f-start"><Input id="f-start" v-model="form.period_start" type="date" required /></FormField>
                        <FormField label="Period end" for="f-end" :error="form.errors.period_end"><Input id="f-end" v-model="form.period_end" type="date" required /></FormField>
                    </div>
                    <FormField label="Due date" for="f-due"><Input id="f-due" v-model="form.due_date" type="date" /></FormField>
                    <FormField label="Amount due" for="f-amt"><Input id="f-amt" v-model="form.amount" type="number" step="0.01" min="0" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-filing">Track filing</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="moving !== null" @update:open="(v) => { if (!v) moving = null; }">
            <DialogContent v-if="moving" class="sm:max-w-md">
                <DialogHeader><DialogTitle>Mark {{ moving.filing.form }} as filed</DialogTitle><DialogDescription>Enter the confirmation number from the BIR.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveMove">
                    <FormField label="Reference number" for="m-ref" :error="move.errors.reference"><Input id="m-ref" v-model="move.reference" required /></FormField>
                    <FormField label="Date filed" for="m-date"><Input id="m-date" v-model="move.filed_on" type="date" required /></FormField>
                    <FormField label="Amount" for="m-amt"><Input id="m-amt" v-model="move.amount" type="number" step="0.01" min="0" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="moving = null">Cancel</Button><Button type="submit" :disabled="move.processing" data-testid="save-move">Mark filed</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
