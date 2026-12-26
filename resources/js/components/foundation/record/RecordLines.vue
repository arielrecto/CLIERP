<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import ItemCell from '@/components/foundation/record/ItemCell.vue';
import { formatMoney } from '@/lib/format';

/**
 * The item lines of a document (purchase order, requisition, RFQ, delivery), the same on a new one and a saved
 * one: every cell reads as text and edits in place. Double-click an item to search for another; quantity, price
 * and VAT change where they stand. Which columns show depends on the document.
 */
export type DocLine = { product_id: string; quantity: string; unit_price: string; tax_rate: string; unit_id?: string; unit?: string | null };
export type LineProduct = { id: number; sku: string; name: string; unit?: string | null; unit_id?: number; units?: { id: number; unit: string; factor: string }[] };
const props = withDefaults(defineProps<{
    products: LineProduct[];
    price?: string;
    vat?: boolean;
    error?: string;
    readonly?: boolean;
}>(), { price: undefined });
const lines = defineModel<DocLine[]>({ required: true });
const blank = (): DocLine => ({ product_id: '', quantity: '', unit_price: '', tax_rate: '12' });
const product = (id: string) => props.products.find((p) => String(p.id) === id);
// The unit a line is counted in: the one picked on the line, else the one it was saved in, else the product's.
const unit = (l: DocLine) => {
    const p = product(l.product_id);
    return p?.units?.find((u) => String(u.id) === l.unit_id)?.unit ?? l.unit ?? p?.unit ?? '';
};
const choices = (l: DocLine) => product(l.product_id)?.units ?? [];
// A new item starts in the unit it is usually bought or sold in.
function pick(l: DocLine, id: string) {
    l.product_id = id;
    const p = product(id);
    l.unit_id = p?.unit_id ? String(p.unit_id) : undefined;
    l.unit = p?.unit ?? null;
}
const amount = (l: DocLine) => Math.round(Number(l.quantity || 0) * Number(l.unit_price || 0) * 100) / 100;
const cols = computed(() => 2 + 1 + (props.price ? 2 : 0) + (props.price && props.vat ? 1 : 0) + (props.readonly ? 0 : 1));
const cell = 'h-8 w-full rounded-none border-0 border-b border-transparent bg-transparent px-1 text-right tabular-nums outline-none transition-colors hover:border-input focus:border-primary';
</script>

<template>
    <div class="grid gap-2 pt-1" data-testid="doc-lines">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[560px] text-sm">
                <thead class="text-left text-muted-foreground">
                    <tr>
                        <th class="py-2 font-medium">Item</th>
                        <th class="w-28 py-2 text-right font-medium">Quantity</th>
                        <th class="w-24 py-2 pl-3 font-medium">Unit</th>
                        <th v-if="price && vat" class="w-24 py-2 text-right font-medium">Tax</th>
                        <th v-if="price" class="w-32 py-2 text-right font-medium">{{ price === 'Price' ? 'Unit price' : price }}</th>
                        <th v-if="price" class="w-32 py-2 text-right font-medium">Total</th>
                        <th v-if="!readonly" class="w-10" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(l, i) in lines" :key="i" class="border-t align-middle">
                        <td class="py-1 pr-2"><ItemCell :model-value="l.product_id" :products="products" :index="i" :readonly="readonly" @update:model-value="(v: string) => pick(l, v)" /></td>
                        <td class="py-1">
                            <span v-if="readonly" class="block text-right tabular-nums">{{ Number(l.quantity || 0).toLocaleString('en-PH', { maximumFractionDigits: 4 }) }}</span>
                            <input v-else v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="0" :aria-label="`Quantity ${i + 1}`" :class="cell">
                        </td>
                        <td class="py-1 pl-3 text-muted-foreground">
                            <select v-if="!readonly && choices(l).length > 1" v-model="l.unit_id" :aria-label="`Unit ${i + 1}`" :data-testid="`unit-${i + 1}`" :class="[cell, 'cursor-pointer text-left']">
                                <option v-for="u in choices(l)" :key="u.id" :value="String(u.id)" class="bg-card">{{ u.unit }}</option>
                            </select>
                            <span v-else :data-testid="`unit-${i + 1}`">{{ unit(l) || '—' }}</span>
                        </td>
                        <td v-if="price && vat" class="py-1 text-right">
                            <span v-if="readonly">{{ Number(l.tax_rate) }}%</span>
                            <select v-else v-model="l.tax_rate" :aria-label="`VAT ${i + 1}`" :class="[cell, 'cursor-pointer']">
                                <option value="12" class="bg-card">12%</option><option value="0" class="bg-card">No VAT</option>
                            </select>
                        </td>
                        <td v-if="price" class="py-1">
                            <span v-if="readonly" class="block text-right tabular-nums">{{ l.unit_price ? formatMoney(Number(l.unit_price)) : '—' }}</span>
                            <input v-else v-model="l.unit_price" type="number" min="0" step="0.0001" placeholder="0.00" :aria-label="`Price ${i + 1}`" :class="cell">
                        </td>
                        <td v-if="price" class="py-1 text-right tabular-nums">{{ l.product_id && l.unit_price ? formatMoney(amount(l)) : '—' }}</td>
                        <td v-if="!readonly" class="py-1 text-right">
                            <button type="button" class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-40" :disabled="lines.length <= 1" :aria-label="`Remove line ${i + 1}`" @click="lines.splice(i, 1)"><Trash2 class="size-4" /></button>
                        </td>
                    </tr>
                    <tr v-if="!lines.length"><td :colspan="cols" class="py-3 text-center text-muted-foreground">No items.</td></tr>
                </tbody>
            </table>
        </div>
        <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
        <button v-if="!readonly" type="button" class="inline-flex w-fit items-center gap-1.5 rounded-md px-1 py-1 text-sm font-medium text-primary hover:underline" data-testid="add-line" @click="lines.push(blank())"><Plus class="size-4" /> Add item</button>
    </div>
</template>
