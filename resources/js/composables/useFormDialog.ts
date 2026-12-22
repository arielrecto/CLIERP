import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { Ref } from 'vue';

/**
 * The create/edit dialog every master-data page needs: open it blank or filled from a row,
 * then POST (new) or PUT (existing). Validation errors stay on `form.errors`.
 */
export function useFormDialog<Row extends { id: number }, Fields extends Record<string, any>>(
    urls: { create: string; update: (row: Row) => string },
    fieldsFor: (row: Row | null) => Fields,
) {
    const open = ref(false);
    const editing = ref(null) as Ref<Row | null>;
    const form = useForm<Fields>(fieldsFor(null));

    function openForm(row: Row | null) {
        editing.value = row;
        form.clearErrors();
        form.defaults(fieldsFor(row)).reset();
        open.value = true;
    }

    function submit() {
        const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
        if (editing.value) {
            form.put(urls.update(editing.value), options);
        } else {
            form.post(urls.create, options);
        }
    }

    return { open, editing, form, openForm, submit };
}
