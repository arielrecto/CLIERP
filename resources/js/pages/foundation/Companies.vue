<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Building2, ChevronRight, Plus } from '@lucide/vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { label } from '@/lib/format';
import type { CompanyRow } from '@/types';

defineProps<{ companies: CompanyRow[]; canCreate: boolean }>();
</script>

<template>
    <Head title="Company" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Company" description="Legal entities, tax class and inventory costing. One installation can serve several companies.">
            <Button v-if="canCreate" as-child><Link href="/foundation/companies/create" data-testid="new-company"><Plus /> New company</Link></Button>
        </PageHeader>

        <p v-if="!companies.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
            No company yet. Create the first one to start using CLIERP.
        </p>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Link
                v-for="c in companies" :key="c.id" :href="`/foundation/companies/${c.id}`"
                class="group grid min-w-0 gap-3 rounded-2xl border bg-card p-5 transition-colors hover:border-primary/40" :data-testid="`company-${c.id}`"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent"><Building2 class="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 class="line-clamp-2 text-base font-semibold leading-snug" :title="c.name">{{ c.name }}</h2>
                        <p class="truncate text-sm text-muted-foreground">{{ c.legal_name || 'No legal name yet' }}</p>
                    </div>
                    <StatusPill :status="c.status" class="shrink-0" />
                </div>
                <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
                    <dt class="text-muted-foreground">TIN</dt><dd class="truncate">{{ c.tin || '—' }}</dd>
                    <dt class="text-muted-foreground">Tax class</dt><dd class="truncate">{{ label(c.tax_class) }}</dd>
                    <dt class="text-muted-foreground">Currency</dt><dd class="truncate">{{ c.currency }}</dd>
                    <dt class="text-muted-foreground">Costing</dt><dd class="truncate">{{ label(c.costing) }}</dd>
                    <dt class="text-muted-foreground">Time zone</dt><dd class="truncate">{{ c.timezone }}</dd>
                </dl>
                <div class="flex items-center justify-between border-t pt-3 text-sm">
                    <span v-if="c.is_current" class="text-xs font-medium text-primary">Working in this company</span><span v-else />
                    <span class="flex items-center gap-1 text-muted-foreground group-hover:text-foreground">Open <ChevronRight class="size-4" /></span>
                </div>
            </Link>
        </div>
    </div>
</template>
