<script setup lang="ts">
import { Button } from '@/components/ui/button';

/**
 * The base layout for every record (contact, employee, and so on): one card holding the header with a large
 * avatar, an editable title, icon lines and a status; folder-style tabs; and a body of sections whose fields
 * edit in place. The Save bar appears only after something has changed.
 */
defineProps<{
    initials: string;
    round?: boolean;
    tone?: 'pink' | 'sage';
    tabs: { key: string; label: string }[];
    editable?: boolean;
    titleError?: string;
    dirty?: boolean;
    processing?: boolean;
}>();
const title = defineModel<string>('title', { required: true });
const tab = defineModel<string>('tab', { required: true });
defineEmits<{ save: []; discard: [] }>();
</script>

<template>
    <div class="flex flex-col gap-3">
        <slot name="crumbs" />
        <article class="overflow-hidden rounded-3xl border bg-card">
            <header class="flex flex-wrap items-start gap-6 p-6 sm:p-8">
                <span class="grid size-24 shrink-0 place-items-center text-3xl font-semibold text-foreground sm:size-32 sm:text-4xl" :class="[round ? 'rounded-full' : 'rounded-3xl', tone === 'sage' ? 'bg-primary/20' : 'bg-[#F3E1E6] dark:bg-[#4a3139]']">{{ initials }}</span>
                <div class="min-w-0 flex-1">
                    <input v-if="editable" v-model="title" aria-label="Name" class="w-full rounded-none border-0 border-b-2 border-transparent bg-transparent pb-1 font-heading text-3xl font-semibold leading-tight outline-none transition-colors hover:border-input focus:border-foreground sm:text-5xl" :class="titleError ? 'border-destructive' : ''" data-testid="f-name">
                    <h1 v-else class="font-heading text-3xl font-semibold leading-tight sm:text-5xl" data-testid="record-title">{{ title }}</h1>
                    <p v-if="titleError" class="mt-1 text-sm text-destructive" role="alert">{{ titleError }}</p>
                    <div class="mt-4 grid gap-2.5 text-base"><slot name="lines" /></div>
                </div>
                <div class="grid justify-items-end gap-2"><slot name="status" /></div>
            </header>

            <div class="flex flex-wrap items-end gap-1 border-b px-4 sm:px-6" role="tablist">
                <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key" :data-testid="`tab-${t.key}`"
                    class="-mb-px rounded-t-2xl border-t-2 px-5 py-3.5 text-base font-medium transition-colors"
                    :class="tab === t.key ? 'border-t-[#c9798f] bg-card text-[#c9798f] dark:border-t-[#eaa9ba] dark:text-[#eaa9ba]' : 'border-t-transparent bg-secondary hover:bg-accent'" @click="tab = t.key">{{ t.label }}</button>
            </div>

            <div class="grid gap-8 p-6 pb-20 sm:p-8 sm:pb-20"><slot /></div>
        </article>

        <div v-if="dirty" class="fixed inset-x-0 bottom-4 z-30 mx-auto flex w-fit max-w-[calc(100vw-2rem)] items-center gap-3 rounded-full border bg-card px-4 py-2 shadow-lg" role="status" data-testid="save-bar">
            <span class="text-sm text-muted-foreground">Unsaved changes</span>
            <Button variant="ghost" size="sm" :disabled="processing" data-testid="discard-record" @click="$emit('discard')">Discard</Button>
            <Button size="sm" :disabled="processing" data-testid="save-record" @click="$emit('save')">Save</Button>
        </div>
    </div>
</template>
