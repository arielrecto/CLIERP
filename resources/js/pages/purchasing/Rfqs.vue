<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Quote = { id: number; vendor: string | null; status: string; total: string | null; lowest: boolean };
type Rfq = { id: number; number: string; status: string; reply_by: string; lines: { id: number; name: string | null; quantity: string }[]; quotations: Quote[] };
const props = defineProps<{ rfqs: Paginated<Rfq> }>();
const { can } = usePermissions();
const manage = computed(() => can('purchasing.rfqs.manage'));

// The list only finds an RFQ: recording, comparing and approving quotations all happen on its sheet.
const rows = computed(() => props.rfqs.data.map((r) => {
    const quoted = r.quotations.filter((q) => q.status !== 'invited');
    const best = quoted.reduce<Quote | null>((b, q) => (q.total !== null && (b === null || Number(q.total) < Number(b.total))) ? q : b, null);
    return { ...r, quoted: quoted.length, best };
}));
</script>

<template>
    <Head title="RFQs and quotations" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="RFQs and vendor quotations" description="Ask several vendors for a price, record what each one offers, compare them side by side, and approve the best into a purchase order. Open an RFQ to work on it.">
            <Button v-if="manage" as-child><Link href="/purchasing/rfqs/create" data-testid="new-rfq"><Plus /> New RFQ</Link></Button>
        </PageHeader>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="border-b text-left text-muted-foreground"><tr><th class="p-3 font-medium">Number</th><th class="p-3 font-medium">Items</th><th class="p-3 font-medium">Reply by</th><th class="p-3 font-medium">Quoted</th><th class="p-3 text-right font-medium">Best total (before VAT)</th><th class="p-3 font-medium">Status</th></tr></thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.id" class="border-b last:border-0" :data-testid="`rfq-${r.number}`">
                        <td class="p-3 font-mono"><Link :href="`/purchasing/rfqs/${r.id}`" class="hover:underline" data-testid="rfq-link">{{ r.number }}</Link></td>
                        <td class="max-w-xs truncate p-3">{{ r.lines.map((l) => `${l.name} × ${Number(l.quantity)}`).join(', ') }}</td>
                        <td class="p-3">{{ r.reply_by }}</td>
                        <td class="p-3 tabular-nums">{{ r.quoted }} of {{ r.quotations.length }}</td>
                        <td class="p-3 text-right tabular-nums">{{ r.best ? formatMoney(Number(r.best.total)) : '—' }}<span v-if="r.best" class="block text-xs text-muted-foreground">{{ r.best.vendor }}</span></td>
                        <td class="p-3"><StatusPill :status="r.status" /></td>
                    </tr>
                    <tr v-if="!rows.length"><td colspan="6" class="p-6 text-center text-muted-foreground">No requests for quotation yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="rfqs" />
    </div>
</template>
