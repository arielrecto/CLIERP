<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/foundation/PageHeader.vue';
import type { SequenceRow } from '@/types';

defineProps<{ year: number; sequences: SequenceRow[] }>();
</script>

<template>
    <Head title="Document numbers" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :title="`Document numbers ${year}`" description="Every document gets PREFIX-YEAR-NUMBER. Numbers restart each year and are never reused." />
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[520px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Prefix</th><th class="p-3 font-medium">Document</th><th class="p-3 text-right font-medium">Issued</th><th class="p-3 font-medium">Next number</th></tr></thead>
                <tbody>
                    <tr v-for="s in sequences" :key="s.prefix" class="border-b last:border-0" :data-testid="`seq-${s.prefix}`">
                        <td class="p-3 font-mono font-medium">{{ s.prefix }}</td><td class="p-3">{{ s.label }}</td>
                        <td class="p-3 text-right tabular-nums">{{ s.last }}</td><td class="p-3 font-mono">{{ s.next }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
