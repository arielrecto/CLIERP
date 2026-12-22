<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { reactive, watch } from 'vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';

type Line = { product_id: string; quantity: string; unit_price: string };
type Product = { id: number; sku: string; name: string; list_price: string; unit: string | null };
const props = defineProps<{ products: Product[]; customerId: string; error?: string }>();
const lines = defineModel<Line[]>({ required: true });
// What the price rules would charge for each row, so a typed price is only needed to override them.
const hints = reactive<Record<number, string>>({});
let timer: ReturnType<typeof setTimeout> | undefined;

async function hint(i: number) {
    const l = lines.value[i];
    if (!l || !l.product_id || !(Number(l.quantity) > 0)) { hints[i] = ''; return; }
    const q = new URLSearchParams({ product_id: l.product_id, quantity: l.quantity });
    if (props.customerId) q.set('contact_id', props.customerId);
    const res = await fetch(`/sales/pricing/check?${q}`, { headers: { Accept: 'application/json' } });
    if (!res.ok) { hints[i] = ''; return; }
    const r = (await res.json()) as { unit: string; free: string; rule: string | null; total: string };
    hints[i] = `${formatMoney(Number(r.unit))} each${Number(r.free) > 0 ? ` + ${Number(r.free)} free` : ''}${r.rule ? ` · ${r.rule}` : ''} · ${formatMoney(Number(r.total))}`;
}
watch(() => [JSON.stringify(lines.value.map((l) => [l.product_id, l.quantity])), props.customerId], () => {
    clearTimeout(timer);
    timer = setTimeout(() => lines.value.forEach((_, i) => hint(i)), 250);
});
const unit = (id: string) => props.products.find((p) => p.id === Number(id))?.unit ?? '';
</script>

<template>
    <fieldset class="grid gap-2">
        <legend class="mb-1 text-sm font-medium">Items</legend>
        <div v-for="(l, i) in lines" :key="i" class="grid gap-1">
            <div class="grid grid-cols-[1fr_6rem_7rem_auto] gap-2">
                <NativeSelect v-model="l.product_id" :aria-label="`Item ${i + 1}`" :options="[{ value: '', label: 'Choose an item…' }, ...products.map((p) => ({ value: String(p.id), label: `${p.sku} · ${p.name}` }))]" />
                <Input v-model="l.quantity" type="number" min="0" step="0.0001" :placeholder="unit(l.product_id) || 'Qty'" :aria-label="`Quantity ${i + 1}`" />
                <Input v-model="l.unit_price" type="number" min="0" step="0.01" placeholder="Auto price" :aria-label="`Price ${i + 1}`" />
                <Button type="button" variant="ghost" size="icon" aria-label="Remove item" :disabled="lines.length === 1" @click="lines.splice(i, 1)"><Trash2 /></Button>
            </div>
            <p v-if="hints[i] && !l.unit_price" class="pl-1 text-xs text-muted-foreground">{{ hints[i] }}</p>
        </div>
        <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
        <Button type="button" variant="outline" size="sm" class="justify-self-start" @click="lines.push({ product_id: '', quantity: '', unit_price: '' })"><Plus /> Add item</Button>
    </fieldset>
</template>
