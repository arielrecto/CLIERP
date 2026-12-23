<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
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
import { formatMoney, label } from '@/lib/format';
import type { Paginated } from '@/types';

type Line = { sku: string; name: string; quantity: string; unit_price: string };
type Req = { id: number; number: string; department: string; need_by: string | null; status: string; total: string; notes: string | null; decision_note: string | null; approver: string | null; can_decide: boolean; lines: Line[] };
const props = defineProps<{ filters: { status: string | null }; requisitions: Paginated<Req>; products: { id: number; sku: string; name: string }[]; vendors: { id: number; name: string }[] }>();
const { can } = usePermissions();
const money = (v: string) => formatMoney(Number(v));
const expanded = reactive(new Set<number>());
const toggle = (id: number) => (expanded.has(id) ? expanded.delete(id) : expanded.add(id));
const filter = ref(props.filters.status ?? '');
const run = () => router.get('/purchasing/requisitions', { status: filter.value || undefined }, { preserveState: true, replace: true });
const act = (r: Req, action: string, data: Record<string, string> = {}) => router.post(`/purchasing/requisitions/${r.id}/${action}`, data, { preserveScroll: true });

const open = ref(false);
const blank = () => ({ product_id: '', quantity: '', unit_price: '' });
const form = useForm({ department: '', need_by: '', notes: '', lines: [blank()] });
const total = computed(() => form.lines.reduce((s, l) => s + Number(l.quantity || 0) * Number(l.unit_price || 0), 0));
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m));
function openForm() {
    form.reset();
    form.clearErrors();
    form.lines = [blank()];
    open.value = true;
}
const create = () => form.post('/purchasing/requisitions', { preserveScroll: true, onSuccess: () => (open.value = false) });

const converting = ref<Req | null>(null);
const convertForm = useForm({ vendor_id: '' });
const askConvert = (r: Req) => { convertForm.reset(); convertForm.clearErrors(); converting.value = r; };
const convert = () => converting.value && convertForm.post(`/purchasing/requisitions/${converting.value.id}/convert`, { preserveScroll: true, onSuccess: () => (converting.value = null) });

const rejecting = ref<Req | null>(null);
const rejectNote = ref('');
const reject = () => { if (rejecting.value && rejectNote.value) { act(rejecting.value, 'reject', { note: rejectNote.value }); rejecting.value = null; rejectNote.value = ''; } };
const tone = (s: string) => ({ pending: 'closed', draft: 'inactive', approved: 'active', converted: 'active', rejected: 'locked' })[s] ?? 'inactive';
</script>

<template>
    <Head title="Requisitions" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Purchase requisitions" description="A department asks for goods. The right approver signs off by amount, then purchasing turns the request into a purchase order.">
            <Button v-if="can('purchasing.requisitions.create')" data-testid="new-requisition" @click="openForm"><Plus /> New requisition</Button>
        </PageHeader>
        <div class="flex gap-2"><NativeSelect v-model="filter" aria-label="Status" class="w-48" :options="[{ value: '', label: 'All statuses' }, ...['draft', 'pending', 'approved', 'rejected', 'converted'].map((s) => ({ value: s, label: label(s) }))]" /><Button variant="outline" @click="run">Filter</Button></div>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Number</th><th class="p-3 font-medium">Department</th><th class="p-3 font-medium">Need by</th><th class="p-3 text-right font-medium">Estimate</th><th class="p-3 font-medium">Approver</th><th class="p-3 font-medium">Status</th><th class="p-3" /></tr></thead>
                <tbody>
                    <template v-for="r in requisitions.data" :key="r.id">
                        <tr class="border-b" :data-testid="`pr-${r.number}`">
                            <td class="p-3 font-mono"><Link :href="`/purchasing/requisitions/${r.id}`" class="hover:underline" data-testid="pr-link">{{ r.number }}</Link> <button type="button" class="text-xs text-muted-foreground hover:underline" :aria-expanded="expanded.has(r.id)" @click="toggle(r.id)">items</button></td>
                            <td class="p-3">{{ r.department }}</td><td class="p-3">{{ r.need_by ?? '—' }}</td><td class="p-3 text-right tabular-nums">{{ money(r.total) }}</td><td class="p-3">{{ r.approver }}</td>
                            <td class="p-3"><StatusPill :status="tone(r.status)" /><span class="ml-1 text-xs text-muted-foreground" :data-testid="`pr-status-${r.number}`">{{ label(r.status) }}</span></td>
                            <td class="p-3"><div class="flex flex-wrap justify-end gap-2">
                                <Button v-if="r.status === 'draft' && can('purchasing.requisitions.create')" size="sm" variant="outline" :data-testid="`submit-${r.number}`" @click="act(r, 'submit')">Submit</Button>
                                <Button v-if="r.can_decide" size="sm" :data-testid="`approve-${r.number}`" @click="act(r, 'approve')">Approve</Button>
                                <Button v-if="r.can_decide" size="sm" variant="outline" @click="rejecting = r">Reject</Button>
                                <Button v-if="r.status === 'approved' && can('purchasing.orders.create')" size="sm" :data-testid="`convert-${r.number}`" @click="askConvert(r)">Make PO</Button>
                            </div></td>
                        </tr>
                        <tr v-if="expanded.has(r.id)" class="border-b bg-muted/30"><td colspan="7" class="p-3">
                            <p v-if="r.decision_note" class="mb-2 text-sm text-muted-foreground">Decision note: {{ r.decision_note }}</p>
                            <table class="w-full text-sm"><tbody><tr v-for="(l, i) in r.lines" :key="i"><td class="py-1 font-mono">{{ l.sku }}</td><td class="py-1">{{ l.name }}</td><td class="py-1 text-right tabular-nums">{{ Number(l.quantity) }} × {{ money(l.unit_price) }}</td></tr></tbody></table>
                        </td></tr>
                    </template>
                    <tr v-if="!requisitions.data.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No requisitions yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="requisitions" />

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>New requisition</DialogTitle><DialogDescription>List what is needed and an estimated VAT-exclusive price per unit.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="create">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField label="Department" for="pr-dept" :error="form.errors.department"><Input id="pr-dept" v-model="form.department" required /></FormField>
                        <FormField label="Need by" for="pr-need" :error="form.errors.need_by"><Input id="pr-need" v-model="form.need_by" type="date" /></FormField>
                        <FormField label="Notes" for="pr-notes"><Input id="pr-notes" v-model="form.notes" /></FormField>
                    </div>
                    <div class="grid gap-2">
                        <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-[1fr_6rem_7rem_auto] items-center gap-2">
                            <NativeSelect v-model="l.product_id" :aria-label="`Item ${i + 1}`" :options="[{ value: '', label: 'Item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" />
                            <Input v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="Qty" :aria-label="`Quantity ${i + 1}`" />
                            <Input v-model="l.unit_price" type="number" min="0" step="0.0001" placeholder="Est. price" :aria-label="`Price ${i + 1}`" />
                            <Button type="button" variant="ghost" size="icon" :disabled="form.lines.length <= 1" :aria-label="`Remove line ${i + 1}`" @click="form.lines.splice(i, 1)"><Trash2 /></Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="w-fit" @click="form.lines.push(blank())"><Plus /> Add line</Button>
                    </div>
                    <p class="text-sm text-muted-foreground">Estimated total {{ formatMoney(total) }}</p>
                    <p v-for="(m, k) in lineErrors" :key="k" class="text-sm text-red-600" role="alert">{{ m }}</p>
                    <DialogFooter><Button type="button" variant="outline" @click="open = false">Cancel</Button><Button type="submit" :disabled="form.processing" data-testid="save-requisition">Save as draft</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!converting" @update:open="(v) => !v && (converting = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Make a purchase order from {{ converting?.number }}</DialogTitle><DialogDescription>Creates a draft order with the estimated prices and 12% VAT. Adjust it before submitting.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="convert">
                    <FormField label="Vendor" for="pr-vendor" :error="convertForm.errors.vendor_id"><NativeSelect id="pr-vendor" v-model="convertForm.vendor_id" :options="[{ value: '', label: 'Choose a vendor…' }, ...vendors.map((v) => ({ value: String(v.id), label: v.name }))]" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="converting = null">Cancel</Button><Button type="submit" :disabled="convertForm.processing || !convertForm.vendor_id" data-testid="confirm-convert">Create order</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!rejecting" @update:open="(v) => !v && (rejecting = null)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ rejecting?.number }}</DialogTitle><DialogDescription>Say why, so the requester can fix and resubmit.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="pr-reason"><Input id="pr-reason" v-model="rejectNote" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = null">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
