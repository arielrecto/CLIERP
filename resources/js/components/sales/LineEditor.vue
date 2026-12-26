<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import ItemCell from '@/components/foundation/record/ItemCell.vue';
import { formatMoney } from '@/lib/format';

type Line = { product_id: string; quantity: string; unit_price: string; unit_id?: string; unit?: string | null };
type Product = { id: number; sku: string; name: string; list_price: string; unit: string | null; unit_id?: number; units?: { id: number; unit: string; factor: string }[] };
const props = defineProps<{ products: Product[]; customerId: string; error?: string }>();
const lines = defineModel<Line[]>({ required: true });
// What the price rules would charge for each row, so a typed price is only needed to override them.
const hints = reactive<Record<number, string>>({});
const ruled = reactive<Record<number, number>>({});
// Running subtotal before VAT: a typed price wins, otherwise what the price rules charge.
const subtotal = defineModel<number>('subtotal', { default: 0 });
const sum = computed(() => lines.value.reduce((s, l, i) => s + (l.unit_price ? Math.round(Number(l.quantity || 0) * Number(l.unit_price) * 100) / 100 : (ruled[i] ?? 0)), 0));
watch(sum, (v) => (subtotal.value = v), { immediate: true });
let timer: ReturnType<typeof setTimeout> | undefined;

async function hint(i: number) {
    const l = lines.value[i];
    if (!l || !l.product_id || !(Number(l.quantity) > 0)) { hints[i] = ''; ruled[i] = 0; return; }
    const q = new URLSearchParams({ product_id: l.product_id, quantity: l.quantity });
    if (props.customerId) q.set('contact_id', props.customerId);
    if (l.unit_id) q.set('unit_id', l.unit_id);
    const res = await fetch(`/sales/pricing/check?${q}`, { headers: { Accept: 'application/json' } });
    if (!res.ok) { hints[i] = ''; ruled[i] = 0; return; }
    const r = (await res.json()) as { unit: string; free: string; rule: string | null; total: string };
    ruled[i] = Number(r.total);
    hints[i] = `${formatMoney(Number(r.unit))} each${Number(r.free) > 0 ? ` + ${Number(r.free)} free` : ''}${r.rule ? ` · ${r.rule}` : ''} · ${formatMoney(Number(r.total))}`;
}
watch(() => [JSON.stringify(lines.value.map((l) => [l.product_id, l.quantity, l.unit_id])), props.customerId], () => {
    clearTimeout(timer);
    timer = setTimeout(() => lines.value.forEach((_, i) => hint(i)), 250);
}, { immediate: true });
const product = (id: string) => props.products.find((p) => p.id === Number(id));
// The unit a line is sold in: the one picked on the line, else the one it was saved in, else the product's.
const unit = (l: Line) => {
    const p = product(l.product_id);
    return p?.units?.find((u) => String(u.id) === l.unit_id)?.unit ?? l.unit ?? p?.unit ?? '';
};
const choices = (l: Line) => product(l.product_id)?.units ?? [];
// A new item starts in the unit it is usually sold in.
function pick(l: Line, id: string) {
    l.product_id = id;
    const p = product(id);
    l.unit_id = p?.unit_id ? String(p.unit_id) : undefined;
    l.unit = p?.unit ?? null;
}
const typed = (l: Line) => Math.round(Number(l.quantity || 0) * Number(l.unit_price) * 100) / 100;
const cell = 'h-8 w-full rounded-none border-0 border-b border-transparent bg-transparent px-1 text-right tabular-nums outline-none transition-colors hover:border-input focus:border-primary';
</script>

<template>
    <div class="grid gap-2 pt-1" data-testid="doc-lines">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[600px] text-sm">
                <thead class="text-left text-muted-foreground">
                    <tr><th class="py-2 font-medium">Item</th><th class="w-28 py-2 text-right font-medium">Quantity</th><th class="w-24 py-2 pl-3 font-medium">Unit</th><th class="w-32 py-2 text-right font-medium">Unit price</th><th class="w-32 py-2 text-right font-medium">Total</th><th class="w-10" /></tr>
                </thead>
                <tbody>
                    <template v-for="(l, i) in lines" :key="i">
                        <tr class="border-t align-middle">
                            <td class="py-1 pr-2"><ItemCell :model-value="l.product_id" :products="products" :index="i" @update:model-value="(v: string) => pick(l, v)" /></td>
                            <td class="py-1"><input v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="0" :aria-label="`Quantity ${i + 1}`" :class="cell"></td>
                            <td class="py-1 pl-3 text-muted-foreground">
                                <select v-if="choices(l).length > 1" v-model="l.unit_id" :aria-label="`Unit ${i + 1}`" :data-testid="`unit-${i + 1}`" :class="[cell, 'cursor-pointer text-left']">
                                    <option v-for="u in choices(l)" :key="u.id" :value="String(u.id)" class="bg-card">{{ u.unit }}</option>
                                </select>
                                <span v-else :data-testid="`unit-${i + 1}`">{{ unit(l) || '—' }}</span>
                            </td>
                            <td class="py-1"><input v-model="l.unit_price" type="number" min="0" step="0.01" placeholder="Auto" :aria-label="`Price ${i + 1}`" :class="cell"></td>
                            <td class="py-1 text-right tabular-nums">{{ l.unit_price ? formatMoney(typed(l)) : (ruled[i] ? formatMoney(ruled[i]) : '—') }}</td>
                            <td class="py-1 text-right"><button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-40" :aria-label="`Remove line ${i + 1}`" :disabled="lines.length === 1" @click="lines.splice(i, 1)"><Trash2 class="size-4" /></button></td>
                        </tr>
                        <tr v-if="hints[i] && !l.unit_price"><td colspan="6" class="pb-1 pl-1 text-xs text-muted-foreground">{{ hints[i] }}</td></tr>
                    </template>
                </tbody>
            </table>
        </div>
        <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
        <button type="button" class="inline-flex w-fit items-center gap-1.5 rounded-md px-1 py-1 text-sm font-medium text-primary hover:underline" data-testid="add-line" @click="lines.push({ product_id: '', quantity: '', unit_price: '' })"><Plus class="size-4" /> Add item</button>
    </div>
</template>
