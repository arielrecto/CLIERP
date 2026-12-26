<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import SearchSelect from '@/components/foundation/SearchSelect.vue';

/**
 * The item of a document line. It reads as text; double-click it (or press Enter on it) and it turns into a
 * product search. A line with no item yet starts as the search.
 */
const props = defineProps<{ products: { id: number; sku: string; name: string; unit?: string | null }[]; index: number; readonly?: boolean }>();
const model = defineModel<string>({ required: true });
const editing = ref(model.value === '');
const picked = computed({
    get: () => (model.value ? Number(model.value) : null),
    set: (v: number | null) => { model.value = v === null ? '' : String(v); },
});
const options = computed(() => props.products.map((p) => ({ value: p.id, label: `${p.sku} · ${p.name}`, hint: p.unit ?? null })));
const shown = computed(() => options.value.find((o) => o.value === picked.value)?.label ?? '');
function done() { if (model.value !== '') editing.value = false; }
// The picked item arrives from the parent a tick after the choice, so close the search once it has.
watch(model, (v) => { if (v !== '') editing.value = false; });
</script>

<template>
    <span v-if="readonly" class="block py-1">{{ shown || '—' }}</span>
    <SearchSelect v-else-if="editing" v-model="picked" :options="options" :label="`Item ${index + 1}`" placeholder="Search an item…" autofocus :testid="`item-search-${index + 1}`" @done="done" />
    <span
        v-else tabindex="0" role="button" :aria-label="`Item ${index + 1}: ${shown}. Double-click to change`" title="Double-click to change"
        class="block cursor-text truncate rounded border-b border-transparent py-1 outline-none hover:border-input focus:border-primary" :data-testid="`item-${index + 1}`"
        @dblclick="editing = true" @keydown.enter.prevent="editing = true"
    >{{ shown }}</span>
</template>
