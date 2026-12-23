<script setup lang="ts">
/**
 * The money summary under a document's items: stacked on the bottom right, the last row (the total) largest.
 * Every document with amounts (orders, quotations, invoices) uses this so totals read the same everywhere.
 */
defineProps<{ rows: { label: string; value: string }[] }>();
</script>

<template>
    <dl class="ml-auto grid w-full max-w-xs gap-1.5 pt-3 tabular-nums" data-testid="draft-total">
        <div v-for="(r, i) in rows" :key="r.label" class="flex items-baseline justify-between gap-6" :class="i === rows.length - 1 ? 'mt-1 border-t pt-2.5 text-lg font-bold' : 'text-base font-semibold'">
            <dt :class="i === rows.length - 1 ? '' : 'text-muted-foreground'">{{ r.label }}</dt>
            <dd>{{ r.value }}</dd>
        </div>
    </dl>
</template>
