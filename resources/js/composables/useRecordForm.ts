import type { FormDataType } from '@inertiajs/core';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

/**
 * The form of a record sheet. Inertia keeps the page when it moves from one record to another of the same kind
 * (a new record's sheet to the saved record after Create, or one record to the next), so the form would still hold
 * the old values. This reloads it from the record whenever the record changes.
 */
export function useRecordForm<T extends FormDataType<T>>(record: () => unknown, fields: () => T) {
    const form = useForm<T>(fields());
    watch(record, () => {
        form.defaults(fields());
        form.reset();
        form.clearErrors();
    });

    return form;
}
