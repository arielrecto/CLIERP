<script setup lang="ts">
import { computed } from 'vue';

/**
 * One line of a record page. It reads like text: no box, no border. The underline shows when the
 * pointer is over it or it has focus, which is the cue that it can be changed in place.
 */
const props = withDefaults(defineProps<{
    label: string;
    type?: 'text' | 'email' | 'tel' | 'number' | 'date' | 'time' | 'select' | 'textarea' | 'checkbox';
    options?: { value: string | number; label: string }[];
    readonly?: boolean;
    error?: string;
    placeholder?: string;
    hint?: string;
    step?: string;
    testid?: string;
}>(), { type: 'text', options: () => [], placeholder: '—' });
const model = defineModel<string | number | boolean | null>();
const id = `rf-${Math.random().toString(36).slice(2, 9)}`;

const shown = computed(() => {
    if (props.type === 'select') return props.options.find((o) => String(o.value) === String(model.value ?? ''))?.label ?? '';
    return model.value == null ? '' : String(model.value);
});
const line = 'w-full rounded-none border-0 border-b bg-transparent px-0 py-0.5 text-sm outline-none transition-colors placeholder:text-muted-foreground/60 focus:border-primary';
const edge = computed(() => (props.error ? 'border-destructive' : 'border-transparent hover:border-input'));
</script>

<template>
    <div class="grid gap-x-6 gap-y-0.5 py-1.5 sm:grid-cols-[minmax(120px,30%)_1fr] sm:items-start">
        <label :for="id" class="text-sm leading-6 text-muted-foreground">{{ label }}<span v-if="hint" class="ml-1 cursor-help text-primary" :title="hint">?</span></label>
        <div class="min-w-0">
            <slot v-if="$slots.default" :id="id" />
            <span v-else-if="readonly && type !== 'checkbox'" class="block py-0.5 text-sm" :data-testid="testid">{{ shown || '—' }}</span>
            <input v-else-if="type === 'checkbox'" :id="id" v-model="model as boolean" type="checkbox" :disabled="readonly" class="size-4 accent-primary" :data-testid="testid">
            <select v-else-if="type === 'select'" :id="id" v-model="model as string" :class="[line, edge, 'cursor-pointer -ml-1']" :data-testid="testid">
                <option v-for="o in options" :key="o.value" :value="o.value" class="bg-card text-foreground">{{ o.label }}</option>
            </select>
            <textarea v-else-if="type === 'textarea'" :id="id" v-model="model as string" rows="3" :placeholder="placeholder" :class="[line, edge, 'resize-y']" :data-testid="testid" />
            <input v-else :id="id" v-model="model as string" :type="type" :step="step" :placeholder="placeholder" :class="[line, edge]" :data-testid="testid">
            <p v-if="error" class="mt-0.5 text-xs text-destructive" role="alert">{{ error }}</p>
        </div>
    </div>
</template>
