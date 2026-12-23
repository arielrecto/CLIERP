<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/**
 * The item rows of a blank document (purchase order, requisition, RFQ, delivery). Same rows on every one, so a new
 * document looks alike everywhere; which columns show depends on the document.
 */
export type DocLine = { product_id: string; quantity: string; unit_price: string; tax_rate: string };
withDefaults(defineProps<{
    products: { id: number; sku: string; name: string }[];
    price?: string;
    vat?: boolean;
    error?: string;
}>(), { price: undefined });
const lines = defineModel<DocLine[]>({ required: true });
const blank = (): DocLine => ({ product_id: '', quantity: '', unit_price: '', tax_rate: '12' });
</script>

<template>
    <div class="grid gap-1.5 pt-1" data-testid="doc-lines">
        <div v-for="(l, i) in lines" :key="i" class="grid items-center gap-1.5 [&_input]:h-8 [&_select]:h-8" :class="price ? (vat ? 'grid-cols-[1fr_5.5rem_7rem_6rem_auto]' : 'grid-cols-[1fr_5.5rem_7rem_auto]') : 'grid-cols-[1fr_7rem_auto]'">
            <NativeSelect v-model="l.product_id" :aria-label="`Item ${i + 1}`" :options="[{ value: '', label: 'Choose an item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" />
            <Input v-model="l.quantity" type="number" min="0" step="0.0001" placeholder="Qty" :aria-label="`Quantity ${i + 1}`" />
            <Input v-if="price" v-model="l.unit_price" type="number" min="0" step="0.0001" :placeholder="price" :aria-label="`Price ${i + 1}`" />
            <NativeSelect v-if="price && vat" v-model="l.tax_rate" :aria-label="`VAT ${i + 1}`" :options="[{ value: '12', label: 'VAT 12%' }, { value: '0', label: 'No VAT' }]" />
            <Button type="button" variant="ghost" size="icon" :disabled="lines.length <= 1" :aria-label="`Remove line ${i + 1}`" @click="lines.splice(i, 1)"><Trash2 /></Button>
        </div>
        <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
        <Button type="button" variant="outline" size="sm" class="w-fit" data-testid="add-line" @click="lines.push(blank())"><Plus /> Add item</Button>
    </div>
</template>
