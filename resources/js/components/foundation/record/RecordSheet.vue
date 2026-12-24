<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Camera, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { RecordAction } from './actions';
import RecordHistory from './RecordHistory.vue';
import RecordMenu from './RecordMenu.vue';

/**
 * The base layout for every record (contact, employee, and so on): one card holding the header with a large
 * avatar, an editable title, icon lines and a status; folder-style tabs; and a body of sections whose fields
 * edit in place. The Save bar appears only after something has changed.
 */
const props = defineProps<{
    initials?: string;
    round?: boolean;
    tone?: 'pink' | 'sage';
    tabs: { key: string; label: string }[];
    editable?: boolean;
    titleError?: string;
    dirty?: boolean;
    processing?: boolean;
    /** A blank record not saved yet: the Save bar stays up (as "Create") and Discard becomes Cancel. */
    creating?: boolean;
    titlePlaceholder?: string;
    /**
     * The record's picture, and which record owns it, so the avatar can be changed in place. Only records that
     * carry a picture pass file-owner (null while the record is still new); without it the sheet has no avatar.
     */
    image?: { id: number; url: string } | null;
    fileOwner?: { type: string; id: number } | null;
    /** Which record this is (alias and id, as its module registered it), for the change history beside the sheet. */
    history?: { type: string; id: number } | null;
    /** The page's own choices for the ⋮ menu (cancel, reject…); Delete is always there, after them. */
    actions?: RecordAction[];
}>();
const title = defineModel<string>('title', { required: true });
const tab = defineModel<string>('tab', { required: true });
defineEmits<{ save: []; discard: [] }>();

const pictured = () => props.fileOwner !== undefined;
// Changing the picture saves at once: it is a file, not a field, and it needs the record to exist first.
const canChangeImage = () => !!props.editable && !!props.fileOwner && !props.creating;
function pickImage(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file && props.fileOwner) router.post('/foundation/files', { ...props.fileOwner, collection: 'image', file }, { forceFormData: true, preserveScroll: true });
    input.value = '';
}
const removeImage = () => props.image && router.delete(`/foundation/files/${props.image.id}`, { preserveScroll: true });
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div class="flex items-center gap-1">
                <slot name="crumbs" />
                <RecordMenu v-if="history && !creating" :actions="actions ?? []" :subject="history" />
            </div>
            <slot name="trail" />
        </div>
        <div class="grid items-start gap-4" :class="history && !creating ? 'xl:grid-cols-[minmax(0,1fr)_20rem]' : ''">
        <article class="min-w-0 overflow-hidden rounded-3xl border bg-card">
            <header class="flex flex-wrap items-start gap-4 p-5 sm:gap-5 sm:p-6">
                <div v-if="pictured()" class="group relative shrink-0">
                    <img v-if="image" :src="image.url" alt="" class="size-16 object-cover sm:size-20" :class="round ? 'rounded-full' : 'rounded-2xl'" data-testid="record-image">
                    <span v-else class="grid size-16 place-items-center text-xl font-semibold text-foreground sm:size-20 sm:text-2xl" :class="[round ? 'rounded-full' : 'rounded-2xl', tone === 'sage' ? 'bg-primary/20' : 'bg-[#F3E1E6] dark:bg-[#4a3139]']">{{ initials }}</span>
                    <template v-if="canChangeImage()">
                        <label class="absolute -bottom-1 -right-1 grid size-7 cursor-pointer place-items-center rounded-full border bg-card shadow transition-opacity hover:bg-accent sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100" title="Change picture">
                            <Camera class="size-3.5" /><span class="sr-only">Change picture</span>
                            <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only" data-testid="image-input" @change="pickImage">
                        </label>
                        <button v-if="image" type="button" class="absolute -left-1 -top-1 grid size-7 place-items-center rounded-full border bg-card shadow transition-opacity hover:bg-accent sm:opacity-0 sm:group-hover:opacity-100" title="Remove picture" data-testid="image-remove" @click="removeImage"><Trash2 class="size-3.5" /><span class="sr-only">Remove picture</span></button>
                    </template>
                </div>
                <div class="min-w-0 flex-1">
                    <input v-if="editable" v-model="title" aria-label="Name" :placeholder="titlePlaceholder" class="w-full rounded-none border-0 border-b-2 border-transparent bg-transparent pb-1 font-heading text-2xl font-semibold leading-tight tracking-tight outline-none transition-colors hover:border-input focus:border-foreground sm:text-3xl" :class="titleError ? 'border-destructive' : ''" data-testid="f-name">
                    <h1 v-else class="font-heading text-2xl font-semibold leading-tight tracking-tight sm:text-3xl" data-testid="record-title">{{ title }}</h1>
                    <p v-if="titleError" class="mt-1 text-sm text-destructive" role="alert">{{ titleError }}</p>
                    <div class="mt-2 grid gap-1 text-sm text-muted-foreground [&_a]:text-foreground"><slot name="lines" /></div>
                </div>
                <div class="grid justify-items-end gap-2"><slot name="status" /></div>
            </header>

            <div class="flex flex-wrap items-end gap-1 border-b px-4 sm:px-6" role="tablist">
                <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key" :data-testid="`tab-${t.key}`"
                    class="-mb-px rounded-t-xl border-t-2 px-4 py-2 text-sm font-medium transition-colors"
                    :class="tab === t.key ? 'border-t-[#c9798f] bg-card text-[#c9798f] dark:border-t-[#eaa9ba] dark:text-[#eaa9ba]' : 'border-t-transparent bg-secondary hover:bg-accent'" @click="tab = t.key">{{ t.label }}</button>
            </div>

            <div class="grid gap-6 p-5 pb-20 sm:p-6 sm:pb-20"><slot /></div>
        </article>
        <RecordHistory v-if="history && !creating" :subject="history" />
        </div>

        <div v-if="dirty || creating" class="fixed inset-x-0 bottom-4 z-30 mx-auto flex w-fit max-w-[calc(100vw-2rem)] items-center gap-3 rounded-full border bg-card px-4 py-2 shadow-lg" role="status" data-testid="save-bar">
            <span class="text-sm text-muted-foreground">{{ creating ? 'New record, not saved yet' : 'Unsaved changes' }}</span>
            <Button variant="ghost" size="sm" :disabled="processing" data-testid="discard-record" @click="$emit('discard')">{{ creating ? 'Cancel' : 'Discard' }}</Button>
            <Button size="sm" :disabled="processing" data-testid="save-record" @click="$emit('save')">{{ creating ? 'Create' : 'Save' }}</Button>
        </div>
    </div>
</template>
