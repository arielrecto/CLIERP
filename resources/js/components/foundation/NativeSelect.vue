<script setup lang="ts">
defineProps<{ id?: string; options: { value: string | number; label: string }[]; disabled?: boolean }>();
const model = defineModel<string | number | null>();
</script>

<template>
    <select
        :id="id"
        v-model="model"
        :disabled="disabled"
        class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 dark:bg-input/30"
    >
        <option v-for="o in options" :key="o.value" :value="o.value" class="text-foreground bg-card">{{ o.label }}</option>
    </select>
</template>
