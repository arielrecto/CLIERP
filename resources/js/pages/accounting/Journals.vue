<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, Undo2 } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { account: string; debit: string; credit: string; memo: string | null };
type Entry = { id: number; number: string; date: string; memo: string; source: string; posted_by: string | null; is_reversal: boolean; reversed: boolean; total: string; lines: Line[] };

const props = defineProps<{ filters: { q: string }; entries: Paginated<Entry>; accounts: { code: string; name: string }[] }>();
const { can } = usePermissions();
const search = ref(props.filters.q);
const today = new Date().toISOString().slice(0, 10);
const money = (v: string) => formatMoney(Number(v));
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));

const open = ref(false);
const blank = () => ({ account: '', debit: '', credit: '', memo: '' });
const form = useForm({ date: today, memo: '', lines: [blank(), blank()] });
const totals = computed(() => ({
    debit: form.lines.reduce((s, l) => s + Math.round(Number(l.debit || 0) * 100), 0) / 100,
    credit: form.lines.reduce((s, l) => s + Math.round(Number(l.credit || 0) * 100), 0) / 100,
}));
const balanced = computed(() => totals.value.debit > 0 && totals.value.debit === totals.value.credit);
function openForm() {
    form.reset();
    form.clearErrors();
    form.lines = [blank(), blank()];
    open.value = true;
}
function post() {
    form.transform((d) => ({ ...d, lines: d.lines.map((l) => ({ ...l, debit: l.debit || null, credit: l.credit || null })) }))
        .post('/accounting/journals', { preserveScroll: true, onSuccess: () => (open.value = false) });
}

const reversing = ref<Entry | null>(null);
const reverseForm = useForm({ date: today, memo: '' });
function askReverse(e: Entry) {
    reverseForm.clearErrors();
    reverseForm.date = today;
    reversing.value = e;
}
function reverse() {
    if (reversing.value) reverseForm.post(`/accounting/journals/${reversing.value.id}/reverse`, { preserveScroll: true, onSuccess: () => (reversing.value = null) });
}
const run = () => router.get('/accounting/journals', { q: search.value || undefined }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Journal entries" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Journal entries" description="Every posting to the general ledger. Entries balance before they post and are never edited: a mistake is fixed by a reversing entry.">
            <Button v-if="can('accounting.journals.post')" data-testid="new-journal" @click="openForm"><Plus /> New journal</Button>
        </PageHeader>

        <form class="flex flex-wrap gap-2" role="search" @submit.prevent="run">
            <Input v-model="search" class="max-w-xs" placeholder="Search number or description" aria-label="Search journals" />
            <Button type="submit" variant="outline">Search</Button>
        </form>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[720px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Number</th><th class="p-3 font-medium">Date</th><th class="p-3 font-medium">Description</th><th class="p-3 font-medium">Source</th><th class="p-3 text-right font-medium">Amount</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <template v-for="e in entries.data" :key="e.id">
                        <tr class="border-b" :data-testid="`journal-${e.number}`">
                            <td class="p-3 font-mono"><button type="button" class="underline-offset-2 hover:underline" :aria-expanded="expanded.has(e.id)" @click="toggle(e.id)">{{ e.number }}</button></td>
                            <td class="p-3">{{ e.date }}</td><td class="p-3">{{ e.memo }}</td><td class="p-3">{{ e.source.replace('_', ' ') }}</td>
                            <td class="p-3 text-right tabular-nums">{{ money(e.total) }}</td>
                            <td class="p-3"><StatusPill :status="e.reversed ? 'closed' : 'active'" /><span class="sr-only">{{ e.reversed ? 'Reversed' : e.is_reversal ? 'Reversal' : 'Posted' }}</span><span aria-hidden="true" class="ml-1 text-xs text-muted-foreground">{{ e.reversed ? 'reversed' : e.is_reversal ? 'reversal' : 'posted' }}</span></td>
                            <td class="p-3 text-right"><Button v-if="can('accounting.journals.reverse') && !e.reversed && !e.is_reversal" variant="outline" size="sm" :data-testid="`reverse-${e.number}`" @click="askReverse(e)"><Undo2 /> Reverse</Button></td>
                        </tr>
                        <tr v-if="expanded.has(e.id)" class="border-b bg-muted/30">
                            <td colspan="7" class="p-3">
                                <table class="w-full text-sm"><tbody>
                                    <tr v-for="(l, i) in e.lines" :key="i"><td class="py-1">{{ l.account }}</td><td class="py-1 text-right tabular-nums">{{ Number(l.debit) ? money(l.debit) : '' }}</td><td class="py-1 text-right tabular-nums">{{ Number(l.credit) ? money(l.credit) : '' }}</td></tr>
                                </tbody></table>
                            </td>
                        </tr>
                    </template>
                    <tr v-if="!entries.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No journals yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="entries" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader><DialogTitle>New journal</DialogTitle><DialogDescription>Each line is either a debit or a credit. Total debits must equal total credits.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="post">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField label="Date" for="j-date" :error="form.errors.date"><Input id="j-date" v-model="form.date" type="date" required /></FormField>
                        <FormField label="Description" for="j-memo" :error="form.errors.memo" class="sm:col-span-2"><Input id="j-memo" v-model="form.memo" required /></FormField>
                    </div>
                    <div class="grid gap-2">
                        <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-[1fr_7rem_7rem_auto] items-center gap-2">
                            <NativeSelect v-model="l.account" :aria-label="`Account line ${i + 1}`" :options="[{ value: '', label: 'Account…' }, ...accounts.map((a) => ({ value: a.code, label: `${a.code} · ${a.name}` }))]" />
                            <Input v-model="l.debit" type="number" min="0" step="0.01" placeholder="Debit" :aria-label="`Debit line ${i + 1}`" :disabled="!!l.credit" />
                            <Input v-model="l.credit" type="number" min="0" step="0.01" placeholder="Credit" :aria-label="`Credit line ${i + 1}`" :disabled="!!l.debit" />
                            <Button type="button" variant="ghost" size="icon" :disabled="form.lines.length <= 2" :aria-label="`Remove line ${i + 1}`" @click="form.lines.splice(i, 1)"><Trash2 /></Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.lines.push(blank())"><Plus /> Add line</Button>
                    </div>
                    <p class="text-sm" data-testid="journal-totals" :class="balanced ? 'text-primary' : 'text-muted-foreground'">Debits {{ money(String(totals.debit)) }} · Credits {{ money(String(totals.credit)) }} · {{ balanced ? 'Balanced' : 'Not balanced' }}</p>
                    <p v-if="form.errors.lines" class="text-sm text-red-600" role="alert" data-testid="journal-error">{{ form.errors.lines }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing || !balanced" data-testid="post-journal">Post journal</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!reversing" @update:open="(v) => !v && (reversing = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reverse {{ reversing?.number }}</DialogTitle><DialogDescription>Posts the mirror entry on the date you choose, which must be in an open period.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reverse">
                    <FormField label="Reversal date" for="r-date" :error="reverseForm.errors.date"><Input id="r-date" v-model="reverseForm.date" type="date" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="reversing = null">Cancel</Button><Button type="submit" :disabled="reverseForm.processing" data-testid="confirm-reverse">Reverse</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
