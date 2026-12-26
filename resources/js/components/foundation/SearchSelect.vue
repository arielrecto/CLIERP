<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { matchesSearch } from '@/lib/search';

/**
 * Pick one record from a long list: type to narrow it, click or Enter to choose. Esc or a click outside leaves
 * the choice as it was. The single-pick partner of SearchMultiSelect. The list floats over the page, so a
 * scrolling table or a card around the field cannot cut it off; it opens upward when there is no room below.
 */
type Option = { value: number; label: string; hint?: string | null };
const props = withDefaults(defineProps<{ options: Option[]; placeholder?: string; empty?: string; label?: string; autofocus?: boolean; testid?: string }>(), {
    placeholder: 'Search…', empty: 'Nothing matches.', label: undefined, autofocus: false, testid: undefined,
});
const model = defineModel<number | null>({ required: true });
const emit = defineEmits<{ done: [] }>();

const listId = `${useId()}-list`;
const root = ref<HTMLElement | null>(null);
const list = ref<HTMLElement | null>(null);
const place = ref<Record<string, string>>({});
const input = ref<HTMLInputElement | null>(null);
const query = ref('');
const open = ref(false);
const active = ref(0);
const shown = computed(() => {
    return props.options.filter((o) => matchesSearch(query.value, o.label, o.hint)).slice(0, 50);
});
const current = computed(() => props.options.find((o) => o.value === model.value));

function choose(o: Option) { model.value = o.value; open.value = false; query.value = ''; emit('done'); }
function position() {
    const r = root.value?.getBoundingClientRect();
    if (!r) return;
    const below = window.innerHeight - r.bottom;
    const up = below < 260 && r.top > below;
    place.value = {
        left: `${r.left}px`, width: `${Math.max(r.width, 256)}px`,
        ...(up ? { bottom: `${window.innerHeight - r.top + 4}px` } : { top: `${r.bottom + 4}px` }),
    };
}
function show() { open.value = true; active.value = 0; position(); }
function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') { e.preventDefault(); if (!open.value) show(); else active.value = Math.min(active.value + 1, shown.value.length - 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = Math.max(active.value - 1, 0); }
    else if (e.key === 'Enter') { e.preventDefault(); const o = shown.value[active.value]; if (open.value && o) choose(o); }
    else if (e.key === 'Escape') { e.preventDefault(); open.value = false; query.value = ''; emit('done'); }
}
const outside = (e: MouseEvent) => { const t = e.target as Node; if (open.value && root.value && !root.value.contains(t) && !list.value?.contains(t)) { open.value = false; query.value = ''; emit('done'); } };
const follow = () => { if (open.value) position(); };
onMounted(() => {
    document.addEventListener('mousedown', outside);
    window.addEventListener('scroll', follow, true);
    window.addEventListener('resize', follow);
    if (props.autofocus) void nextTick(() => { input.value?.focus(); show(); });
});
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', outside);
    window.removeEventListener('scroll', follow, true);
    window.removeEventListener('resize', follow);
});
</script>

<template>
    <div ref="root" class="relative">
        <div class="flex h-8 w-full items-center gap-1 rounded-md border border-input bg-card px-2 text-sm focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50">
            <input
                ref="input" v-model="query" type="text" role="combobox" :aria-label="label" :aria-expanded="open" :aria-controls="listId" autocomplete="off"
                :placeholder="current?.label ?? placeholder" class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-muted-foreground" :data-testid="testid"
                @focus="show" @input="show" @keydown="onKey"
            >
            <ChevronDown class="size-4 shrink-0 text-muted-foreground" />
        </div>
        <Teleport to="body">
            <ul v-show="open" :id="listId" ref="list" role="listbox" :style="place" class="fixed z-50 max-h-64 overflow-y-auto rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-md">
                <li
                    v-for="(o, i) in shown" :key="o.value" role="option" :aria-selected="o.value === model"
                    class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5" :class="i === active ? 'bg-accent' : ''" :data-testid="`option-${o.label}`"
                    @mouseenter="active = i" @mousedown.prevent="choose(o)"
                >
                    <span class="min-w-0 flex-1 truncate">{{ o.label }}</span>
                    <span v-if="o.hint" class="shrink-0 text-xs text-muted-foreground">{{ o.hint }}</span>
                </li>
                <li v-if="!shown.length" class="px-2 py-1.5 text-muted-foreground">{{ empty }}</li>
            </ul>
        </Teleport>
    </div>
</template>
