<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, CalendarDays, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import RecordLines, { type DocLine, type LineProduct } from '@/components/foundation/record/RecordLines.vue';
import RecordField from '@/components/foundation/record/RecordField.vue';
import RecordLine from '@/components/foundation/record/RecordLine.vue';
import RecordSection from '@/components/foundation/record/RecordSection.vue';
import RecordTotals from '@/components/foundation/record/RecordTotals.vue';
import RecordTrail, { type TrailStep } from '@/components/foundation/record/RecordTrail.vue';
import type { RecordAction } from '@/components/foundation/record/actions';
import RecordSheet from '@/components/foundation/record/RecordSheet.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { useRecordForm } from '@/composables/useRecordForm';
import { formatMoney, label } from '@/lib/format';

type Req = {
    id: number; number: string; department: string; department_id?: number | null; need_by: string | null; status: string; total: string; notes: string | null; decision_note: string | null; approver: string | null;
    can_decide: boolean; lines: { product_id: number; sku: string; name: string; quantity: string; unit_price: string; unit_id: number | null; unit: string | null }[]; order: { id: number; number: string } | null; trail?: TrailStep[];
};
const props = defineProps<{ requisition: Req | null; vendors: { id: number; name: string }[]; products?: LineProduct[]; departments?: { id: number; name: string }[] | null }>();
const isNew = computed(() => props.requisition === null);
const BLANK: Req = { id: 0, number: '', department: '', need_by: null, status: 'draft', total: '0', notes: null, decision_note: null, approver: null, can_decide: false, lines: [], order: null };
const { can } = usePermissions();
const r = computed(() => props.requisition ?? BLANK);
const money = (v: string | number) => formatMoney(Number(v));
const canEdit = computed(() => (isNew.value || r.value.status === 'draft') && can('purchasing.requisitions.create'));
const tabs = computed(() => isNew.value ? [] : [{ key: 'lines', label: 'Items' }, { key: 'details', label: 'Details' }]);
const tab = ref('lines');

// One form holds the header and the item lines, new or saved, so any change brings up Save.
const fields = () => ({
    department: r.value.department, department_id: r.value.department_id ? String(r.value.department_id) : '', need_by: r.value.need_by ?? '', notes: r.value.notes ?? '',
    lines: (isNew.value ? [{ product_id: '', quantity: '', unit_price: '', tax_rate: '0' }] : r.value.lines.map((l) => ({ product_id: String(l.product_id), quantity: String(Number(l.quantity)), unit_price: String(Number(l.unit_price)), tax_rate: '0', unit_id: l.unit_id ? String(l.unit_id) : undefined, unit: l.unit }))) as DocLine[],
});
const form = useRecordForm(() => r.value.id, fields);
// With Employees on, the department is picked from its departments; with it off, it is typed.
const pickDepartment = computed(() => canEdit.value && Array.isArray(props.departments));
const departmentOptions = computed(() => [{ value: '', label: 'Choose a department' }, ...(props.departments ?? []).map((d) => ({ value: String(d.id), label: d.name }))]);
const lineErrors = computed(() => Object.entries(form.errors).filter(([k]) => k.startsWith('lines')).map(([, m]) => m).join(' '));
const estimate = computed(() => form.lines.reduce((s, l) => s + Number(l.quantity || 0) * Number(l.unit_price || 0), 0));
form.transform((d) => ({
    ...d, department_id: d.department_id ? Number(d.department_id) : null, need_by: d.need_by || null, notes: d.notes || null,
    lines: d.lines.filter((l) => l.product_id).map((l) => ({ product_id: Number(l.product_id), quantity: l.quantity, unit_price: l.unit_price || 0, unit_id: l.unit_id ? Number(l.unit_id) : null })),
}));
const save = () => isNew.value
    ? form.post('/purchasing/requisitions')
    : form.put(`/purchasing/requisitions/${r.value.id}`, { preserveScroll: true, onSuccess: () => form.defaults(fields()).reset() });
const discard = () => { if (isNew.value) { router.visit('/purchasing/requisitions'); return; } form.reset(); form.clearErrors(); };
const act = (a: string, data: Record<string, string> = {}) => router.post(`/purchasing/requisitions/${r.value.id}/${a}`, data, { preserveScroll: true });
const actions = computed<RecordAction[]>(() => [
    { label: 'Reject', testid: 'reject-requisition', when: r.value.can_decide, run: () => (rejecting.value = true) },
]);

const converting = ref(false);
const convertForm = useForm({ vendor_id: '' });
const convert = () => convertForm.post(`/purchasing/requisitions/${r.value.id}/convert`);
const rejecting = ref(false);
const note = ref('');
const reject = () => { if (note.value) { act('reject', { note: note.value }); rejecting.value = false; note.value = ''; } };
</script>

<template>
    <Head :title="isNew ? 'New requisition' : r.number" />
    <div class="p-4 md:p-6">
        <RecordSheet :actions="actions" :history="isNew ? null : { type: 'requisition', id: r.id }" v-model:tab="tab" :title="isNew ? 'New requisition' : r.number" :initials="isNew ? '+' : r.department.slice(0, 2)" tone="sage" :tabs="tabs" :creating="isNew" :dirty="form.isDirty" :processing="form.processing" @save="save" @discard="discard">
            <template #crumbs><p class="text-sm text-muted-foreground"><Link href="/purchasing/requisitions" class="underline">Requisitions</Link> / {{ isNew ? 'New' : r.number }}</p></template>
            <template v-if="!isNew" #lines>
                <RecordLine :icon="Building2">{{ r.department }}</RecordLine>
                <RecordLine :icon="CalendarDays">{{ r.need_by ? `Need by ${r.need_by}` : 'No date needed' }}</RecordLine>
                <RecordLine :icon="Wallet">{{ money(r.total) }} <span class="text-muted-foreground">estimate</span></RecordLine>
            </template>
            <template v-if="!isNew && r.trail" #trail><RecordTrail :steps="r.trail" current="requisition" /></template>
            <template v-if="!isNew" #status>
                <StatusPill :status="r.status" data-testid="pr-status" />
                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="r.status === 'draft' && can('purchasing.requisitions.create')" size="sm" variant="outline" data-testid="submit-requisition" @click="act('submit')">Submit</Button>
                    <Button v-if="r.can_decide" size="sm" data-testid="approve-requisition" @click="act('approve')">Approve</Button>
                    <Button v-if="r.status === 'approved' && can('purchasing.orders.create')" size="sm" data-testid="convert-requisition" @click="converting = true">Make PO</Button>
                </div>
            </template>

            <template v-if="isNew">
                <RecordSection title="Requisition">
                    <RecordField v-if="pickDepartment" v-model="form.department_id" label="Department" type="select" :options="departmentOptions" testid="f-department" :error="form.errors.department_id" />
                    <RecordField v-else v-model="form.department" label="Department" :error="form.errors.department" />
                    <RecordField v-model="form.need_by" label="Need by" type="date" :error="form.errors.need_by" />
                    <RecordField v-model="form.notes" label="Notes" :error="form.errors.notes" />
                </RecordSection>
                <RecordSection title="Items">
                    <p class="text-sm text-muted-foreground">List what is needed and an estimated VAT-exclusive price per unit.</p>
                    <RecordLines v-model="form.lines" :products="products ?? []" price="Est. price" :error="lineErrors" />
                    <RecordTotals :rows="[{ label: 'Estimated total', value: money(estimate) }]" />
                </RecordSection>
            </template>

            <template v-else-if="tab === 'details'">
                <RecordSection title="Requisition">
                    <RecordField v-if="pickDepartment" v-model="form.department_id" label="Department" type="select" :options="departmentOptions" testid="f-department" :error="form.errors.department_id" />
                    <RecordField v-else v-model="form.department" label="Department" :readonly="!canEdit" :error="form.errors.department" />
                    <RecordField v-model="form.need_by" label="Need by" type="date" :readonly="!canEdit" :error="form.errors.need_by" />
                    <RecordField v-model="form.notes" label="Notes" :readonly="!canEdit" :error="form.errors.notes" />
                    <p v-if="!canEdit" class="text-sm text-muted-foreground">Only a draft requisition can be changed.</p>
                </RecordSection>
                <RecordSection title="Approval">
                    <RecordField :model-value="r.approver ?? 'No approval needed'" label="Approver for this amount" readonly />
                    <RecordField v-if="r.decision_note" :model-value="r.decision_note" label="Decision note" readonly />
                </RecordSection>
                <RecordSection v-if="r.order" title="Purchase order"><p class="text-sm">Became <Link :href="`/purchasing/orders/${r.order.id}`" class="underline" data-testid="order-link">{{ r.order.number }}</Link>.</p></RecordSection>
            </template>

            <RecordSection v-else title="Items">
                <p v-if="canEdit" class="text-sm text-muted-foreground">Double-click an item to change it; edit quantities and prices where they stand.</p>
                <RecordLines v-if="canEdit" v-model="form.lines" :products="products ?? []" price="Est. price" :error="lineErrors" />
                <RecordLines v-else :model-value="form.lines" :products="r.lines.map((l) => ({ id: l.product_id, sku: l.sku, name: l.name }))" price="Est. price" readonly />
                <RecordTotals :rows="[{ label: 'Estimated total', value: money(canEdit ? estimate : r.total) }]" />
            </RecordSection>
        </RecordSheet>

        <Dialog v-model:open="converting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Make a purchase order from {{ r.number }}</DialogTitle><DialogDescription>Creates a draft order with the estimated prices and 12% VAT. Adjust it before submitting.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="convert">
                    <FormField label="Vendor" for="pr-vendor" :error="convertForm.errors.vendor_id"><NativeSelect id="pr-vendor" v-model="convertForm.vendor_id" :options="[{ value: '', label: 'Choose a vendor…' }, ...vendors.map((v) => ({ value: String(v.id), label: v.name }))]" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="converting = false">Cancel</Button><Button type="submit" :disabled="convertForm.processing || !convertForm.vendor_id" data-testid="confirm-convert">Create order</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="rejecting">
            <DialogContent class="sm:max-w-md">
                <DialogHeader><DialogTitle>Reject {{ r.number }}</DialogTitle><DialogDescription>Say why, so the requester can fix and resubmit.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="reject"><FormField label="Reason" for="pr-reason"><Input id="pr-reason" v-model="note" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="rejecting = false">Cancel</Button><Button type="submit">Reject</Button></DialogFooter></form>
            </DialogContent>
        </Dialog>
    </div>
</template>
