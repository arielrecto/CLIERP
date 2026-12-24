<script setup lang="ts">
import { Check, ChevronDown, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';

/**
 * Pick several records from a long list: type to narrow it, click (or Enter) to add or remove one. What is
 * chosen shows as chips; Backspace in an empty search removes the last chip. Used wherever a form picks many
 * of something (vendors to invite, and so on).
 */
type Option = { value: number; label: string; hint?: string | null };
const props = withDefaults(defineProps<{ options: Option[]; placeholder?: string; empty?: string; id?: string; testid?: string }>(), {
    placeholder: 'Search…', empty: 'Nothing matches.', id: undefined, testid: undefined,
});
const model = defineModel<number[]>({ required: true });

const uid = useId();
const listId = `${uid}-list`;
const root = ref<HTMLElement | null>(null);
const input = ref<HTMLInputElement | null>(null);
const query = ref('');
const open = ref(false);
const active = ref(0);

const chosen = computed(() => model.value.map((v) => props.options.find((o) => o.value === v)).filter((o): o is Option => o !== undefined));
const shown = computed(() => {
    const q = query.value.trim().toLowerCase();
    return q ? props.options.filter((o) => o.label.toLowerCase().includes(q) || (o.hint ?? '').toLowerCase().includes(q)) : props.options;
});
const isOn = (v: number) => model.value.includes(v);

function toggle(o: Option) {
    model.value = isOn(o.value) ? model.value.filter((v) => v !== o.value) : [...model.value, o.value];
    query.value = '';
    void nextTick(() => input.value?.focus());
}
function show() { open.value = true; active.value = 0; }
function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') { e.preventDefault(); if (!open.value) show(); else active.value = Math.min(active.value + 1, shown.value.length - 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = Math.max(active.value - 1, 0); }
    else if (e.key === 'Enter') { e.preventDefault(); const o = shown.value[active.value]; if (open.value && o) toggle(o); }
    else if (e.key === 'Escape') { open.value = false; }
    else if (e.key === 'Backspace' && query.value === '' && model.value.length) { model.value = model.value.slice(0, -1); }
}
const outside = (e: MouseEvent) => { if (root.value && !root.value.contains(e.target as Node)) open.value = false; };
onMounted(() => document.addEventListener('mousedown', outside));
onBeforeUnmount(() => document.removeEventListener('mousedown', outside));
</script>

<template>
    <div ref="root" class="relative">
        <div
            class="flex min-h-9 w-full cursor-text flex-wrap items-center gap-1.5 rounded-md border border-input bg-transparent px-2 py-1 text-sm shadow-xs transition-colors focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 dark:bg-input/30"
            @click="input?.focus(); show()"
        >
            <span v-for="o in chosen" :key="o.value" class="inline-flex items-center gap-1 rounded-full bg-primary/15 py-0.5 pr-1 pl-2.5 text-xs font-medium" :data-testid="`chip-${o.label}`">
                {{ o.label }}
                <button type="button" class="grid size-4 place-items-center rounded-full hover:bg-primary/25" :aria-label="`Remove ${o.label}`" @click.stop="toggle(o)"><X class="size-3" /></button>
            </span>
            <input
                :id="id" ref="input" v-model="query" type="text" role="combobox" :aria-expanded="open" :aria-controls="listId" autocomplete="off"
                :placeholder="chosen.length ? '' : placeholder" class="min-w-24 flex-1 bg-transparent py-0.5 outline-none placeholder:text-muted-foreground" :data-testid="testid"
                @focus="show" @input="show" @keydown="onKey"
            >
            <ChevronDown class="size-4 shrink-0 text-muted-foreground" />
        </div>
        <ul
            v-show="open" :id="listId" role="listbox" aria-multiselectable="true"
            class="absolute z-40 mt-1 max-h-64 w-full overflow-y-auto rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-md"
        >
            <li
                v-for="(o, i) in shown" :key="o.value" role="option" :aria-selected="isOn(o.value)"
                class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5" :class="i === active ? 'bg-accent' : ''" :data-testid="`option-${o.label}`"
                @mouseenter="active = i" @mousedown.prevent="toggle(o)"
            >
                <span class="grid size-4 shrink-0 place-items-center rounded border" :class="isOn(o.value) ? 'border-primary bg-primary text-primary-foreground' : 'border-input'"><Check v-if="isOn(o.value)" class="size-3" /></span>
                <span class="min-w-0 flex-1 truncate">{{ o.label }}</span>
                <span v-if="o.hint" class="shrink-0 text-xs text-muted-foreground">{{ o.hint }}</span>
            </li>
            <li v-if="!shown.length" class="px-2 py-1.5 text-muted-foreground">{{ empty }}</li>
        </ul>
    </div>
</template>
