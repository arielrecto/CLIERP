<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ClipboardCheck } from '@lucide/vue';
import { reactive, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { id: number; sku: string | null; name: string | null; unit: string | null; system: string; counted: string | null; variance: string | null; variance_value: string | null };
type Count = { id: number; number: string; warehouse: string | null; date: string; status: string; note: string | null; counted: number; items: number; variance_value: string; lines: Line[] };
const props = defineProps<{ counts: Paginated<Count>; warehouses: { id: number; code: string; name: string }[]; today: string }>();
const { can } = usePermissions();
const qty = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });

const open = ref(false);
const form = useForm({ warehouse_id: '', count_date: props.today, note: '' });
function openForm() { form.reset(); form.clearErrors(); form.warehouse_id = String(props.warehouses[0]?.id ?? ''); form.count_date = props.today; open.value = true; }
const start = () => form.transform((d) => ({ ...d, note: d.note || null })).post('/inventory/counts', { preserveScroll: true, onSuccess: () => (open.value = false) });

const sheet = ref<Count | null>(null);
const entered = reactive<Record<number, string>>({});
const sheetForm = useForm({ counted: {} as Record<number, string> });
function openSheet(c: Count) { sheetForm.clearErrors(); for (const l of c.lines) entered[l.id] = l.counted ?? ''; sheet.value = c; }
const save = () => { if (!sheet.value) return; sheetForm.counted = { ...entered }; sheetForm.put(`/inventory/counts/${sheet.value.id}`, { preserveScroll: true, onSuccess: () => (sheet.value = null) }); };
const post = (c: Count) => router.post(`/inventory/counts/${c.id}/post`, {}, { preserveScroll: true });
const diff = (l: Line) => (entered[l.id] === '' || entered[l.id] === undefined ? null : Number(entered[l.id]) - Number(l.system));
// Before posting the difference is live from what was typed; afterwards it is what the count changed.
const shownVariance = (l: Line, draft: boolean) => (draft ? diff(l) : l.variance === null ? null : Number(l.variance));
</script>

<template>
    <Head title="Stock counts" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Stock counts" description="Count a warehouse against what the books say. Posting turns each difference into a count-variance adjustment, so a shortage becomes an inventory loss.">
            <Button v-if="can('inventory.counts.manage')" data-testid="start-count" @click="openForm"><ClipboardCheck /> Start count</Button>
        </PageHeader>

        <SectionCard title="Physical counts">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Count</th><th class="p-2 font-medium">Warehouse</th><th class="p-2 font-medium">Date</th><th class="p-2 text-right font-medium">Counted</th><th class="p-2 text-right font-medium">Variance</th><th class="p-2 font-medium">Status</th><th class="p-2" /></tr></thead>
                    <tbody>
                        <tr v-for="c in counts.data" :key="c.id" class="border-b last:border-0" :data-testid="`count-${c.number}`">
                            <td class="p-2 font-mono">{{ c.number }}</td><td class="p-2">{{ c.warehouse }}</td><td class="p-2">{{ c.date }}</td>
                            <td class="p-2 text-right tabular-nums">{{ c.counted }} of {{ c.items }}</td>
                            <td class="p-2 text-right tabular-nums">{{ c.status === 'posted' ? formatMoney(Number(c.variance_value)) : '—' }}</td>
                            <td class="p-2"><StatusPill :status="c.status === 'posted' ? 'posted' : 'draft'" /></td>
                            <td class="p-2"><div class="flex justify-end gap-2">
                                <Button size="sm" variant="outline" :data-testid="`open-${c.number}`" @click="openSheet(c)">{{ c.status === 'draft' && can('inventory.counts.manage') ? 'Enter counts' : 'View' }}</Button>
                                <Button v-if="c.status === 'draft' && can('inventory.counts.post')" size="sm" :disabled="!c.counted" :data-testid="`post-${c.number}`" @click="post(c)">Post</Button>
                            </div></td>
                        </tr>
                        <tr v-if="!counts.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No counts yet. Start one for a warehouse.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>
        <Pagination :page="counts" />

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Start a stock count</DialogTitle><DialogDescription>The sheet lists every item with stock in the warehouse, with what the books say.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="start">
                    <FormField label="Warehouse" for="c-wh" :error="form.errors.warehouse_id"><NativeSelect id="c-wh" v-model="form.warehouse_id" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" /></FormField>
                    <FormField label="Count date" for="c-date" :error="form.errors.count_date"><Input id="c-date" v-model="form.count_date" type="date" required /></FormField>
                    <FormField label="Note" for="c-note"><Input id="c-note" v-model="form.note" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-count">Start</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!sheet" @update:open="(v) => !v && (sheet = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>{{ sheet?.number }} · {{ sheet?.warehouse }}</DialogTitle><DialogDescription>{{ sheet?.status === 'draft' ? 'Leave a line blank if it was not counted; it is skipped when you post.' : 'Posted. The variance is what the count changed.' }}</DialogDescription></DialogHeader>
                <form v-if="sheet" class="grid gap-3" @submit.prevent="save">
                    <div v-for="l in sheet.lines" :key="l.id" class="grid grid-cols-[1fr_6rem_8rem_5rem] items-center gap-2 text-sm">
                        <span><b>{{ l.name }}</b><span class="block font-mono text-xs text-muted-foreground">{{ l.sku }}</span></span>
                        <span class="text-right tabular-nums" title="On the books">{{ qty(l.system) }} {{ l.unit }}</span>
                        <Input v-if="sheet.status === 'draft'" v-model="entered[l.id]" type="number" min="0" step="0.0001" placeholder="Counted" :aria-label="`Counted ${l.name}`" :data-testid="`counted-${l.sku}`" />
                        <span v-else class="text-right tabular-nums">{{ l.counted === null ? '—' : qty(l.counted) }}</span>
                        <span class="text-right tabular-nums" :class="(shownVariance(l, sheet.status === 'draft') ?? 0) < 0 ? 'text-destructive' : ''">{{ shownVariance(l, sheet.status === 'draft') === null ? '' : qty(String(shownVariance(l, sheet.status === 'draft'))) }}</span>
                    </div>
                    <p v-if="sheetForm.errors.counted" class="text-sm text-red-600" role="alert">{{ sheetForm.errors.counted }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="sheet = null">Close</Button><Button v-if="sheet.status === 'draft'" type="submit" :disabled="sheetForm.processing" data-testid="save-sheet">Save counts</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
