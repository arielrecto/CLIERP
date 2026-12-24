<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { matchesSearch } from '@/lib/search';

type Row = { type: string; kind: string; id: number; name: string; deleted_at: string | null; by: string | null; restore: string | null };
const props = defineProps<{ records: Row[] }>();
const search = ref('');
const shown = computed(() => props.records.filter((r) => matchesSearch(search.value, r.name, r.kind)));
const restore = (r: Row) => router.post(`/foundation/deleted/${r.type}/${r.id}/restore`);
</script>

<template>
    <Head title="Deleted records" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Deleted records" description="Nothing is erased. A deleted record waits here and can be restored to its list.">
            <input v-model="search" type="search" aria-label="Search deleted records" placeholder="Search…" class="h-9 w-56 rounded-md border bg-card px-3 text-sm">
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Record</th><th class="p-3 font-medium">Kind</th><th class="p-3 font-medium">Deleted</th><th class="p-3 font-medium">By</th><th class="p-3" /></tr></thead>
                <tbody>
                    <tr v-for="r in shown" :key="`${r.type}-${r.id}`" class="border-b last:border-0" :data-testid="`deleted-${r.name}`">
                        <td class="p-3 font-medium">{{ r.name }}</td>
                        <td class="p-3">{{ r.kind }}</td>
                        <td class="p-3 whitespace-nowrap">{{ r.deleted_at ? formatDateTime(r.deleted_at) : '—' }}</td>
                        <td class="p-3">{{ r.by ?? '—' }}</td>
                        <td class="p-3 text-right">
                            <Button v-if="!r.restore" size="sm" variant="outline" data-testid="restore-record" @click="restore(r)">Restore</Button>
                            <span v-else class="text-xs text-muted-foreground">{{ r.restore }}</span>
                        </td>
                    </tr>
                    <tr v-if="!shown.length"><td colspan="5" class="p-8 text-center text-muted-foreground">Nothing deleted.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
