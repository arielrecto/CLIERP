<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BadgeCheck, Banknote, Contact, ShoppingCart } from '@lucide/vue';
import KpiCard from '@/components/foundation/KpiCard.vue';
import KpiRow from '@/components/foundation/KpiRow.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

type Vendor = { id: number; name: string; tin: string | null; atc: string | null; active: boolean; open_orders: number; open_value: string; payable: string; last_order: string | null };
defineProps<{ vendors: Vendor[]; totals: { active: number; with_tin: number; payable: string; open_orders: number } }>();
const { can } = usePermissions();
</script>

<template>
    <Head title="Vendors" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Vendors" description="Who we buy from and what is open with each. A vendor's profile, TIN and withholding code are kept in Contacts, so the same record serves every module.">
            <Button v-if="can('contacts.contacts.create')" as-child><Link href="/contacts">Add a vendor in Contacts</Link></Button>
        </PageHeader>
        <KpiRow>
            <KpiCard :value="String(totals.active)" label="Active vendors" :icon="Contact" tone="pink" />
            <KpiCard :value="String(totals.with_tin)" label="With a TIN on file" note="Needed for input VAT and EWT" :icon="BadgeCheck" />
            <KpiCard :value="formatMoney(Number(totals.payable))" label="Invoiced, net payable" note="Payments come with Payables" :icon="Banknote" tone="pink" />
            <KpiCard :value="String(totals.open_orders)" label="Open purchase orders" :icon="ShoppingCart" />
        </KpiRow>
        <SectionCard title="Vendor list">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="border-b text-left text-muted-foreground"><tr><th class="p-2 font-medium">Vendor</th><th class="p-2 font-medium">TIN</th><th class="p-2 font-medium">Withholding</th><th class="p-2 text-right font-medium">Open orders</th><th class="p-2 text-right font-medium">Net payable</th><th class="p-2 font-medium">Last order</th><th class="p-2 font-medium">Status</th></tr></thead>
                    <tbody>
                        <tr v-for="v in vendors" :key="v.id" class="border-b last:border-0" :data-testid="`vendor-${v.name}`">
                            <td class="p-2 font-medium">{{ v.name }}</td><td class="p-2 font-mono text-xs">{{ v.tin ?? '—' }}</td><td class="p-2">{{ v.atc ?? '—' }}</td>
                            <td class="p-2 text-right tabular-nums">{{ v.open_orders }} <span class="text-muted-foreground">· {{ formatMoney(Number(v.open_value)) }}</span></td>
                            <td class="p-2 text-right tabular-nums">{{ formatMoney(Number(v.payable)) }}</td><td class="p-2">{{ v.last_order ?? '—' }}</td>
                            <td class="p-2"><StatusPill :status="v.active ? 'active' : 'inactive'" /></td>
                        </tr>
                        <tr v-if="!vendors.length"><td colspan="7" class="p-6 text-center text-muted-foreground">No vendors yet. Mark a contact as a vendor in Contacts.</td></tr>
                    </tbody>
                </table>
            </div>
        </SectionCard>
    </div>
</template>
