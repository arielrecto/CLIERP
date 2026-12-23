<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Warehouse = { id: number; code: string; name: string; address: string | null; is_default: boolean; is_active: boolean; items: number; value: string };
defineProps<{ warehouses: Warehouse[] }>();
const { can } = usePermissions();

</script>

<template>
    <Head title="Warehouses" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Warehouses" description="Where stock is kept. The code is fixed once created because the stock ledger refers to it.">
            <Button v-if="can('inventory.warehouses.configure')" as-child><Link href="/inventory/warehouses/create" data-testid="new-warehouse"><Plus /> New warehouse</Link></Button>
        </PageHeader>
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Code</th><th class="p-3 font-medium">Name</th><th class="p-3 font-medium">Address</th><th class="p-3 text-right font-medium">Items</th><th class="p-3 text-right font-medium">Stock value</th><th class="p-3 font-medium">Status</th></tr></thead>
                <tbody>
                    <tr v-for="w in warehouses" :key="w.id" class="border-b last:border-0" :data-testid="`warehouse-${w.code}`">
                        <td class="p-3 font-mono">{{ w.code }}</td>
                        <td class="p-3 font-medium"><Link :href="`/inventory/warehouses/${w.id}`" class="hover:underline" data-testid="warehouse-link">{{ w.name }}</Link><span v-if="w.is_default" class="ml-2 rounded-full bg-accent px-2 py-0.5 text-xs font-normal">Default</span></td>
                        <td class="p-3">{{ w.address ?? '—' }}</td><td class="p-3 text-right tabular-nums">{{ w.items }}</td><td class="p-3 text-right tabular-nums">{{ formatMoney(Number(w.value)) }}</td>
                        <td class="p-3"><StatusPill :status="w.is_active ? 'active' : 'inactive'" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
