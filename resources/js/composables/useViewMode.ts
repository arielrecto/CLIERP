import { onMounted, ref, watch } from 'vue';

export type ViewMode = 'cards' | 'table';

/**
 * Card/table choice, remembered per page between visits. The saved choice is read after mount,
 * because the server renders the page first and cannot see localStorage (reading it earlier
 * would make the browser's first render differ from the server's).
 */
export function useViewMode(key: string, fallback: ViewMode = 'table') {
    const storageKey = `clierp.view.${key}`;
    const mode = ref<ViewMode>(fallback);

    onMounted(() => {
        const saved = localStorage.getItem(storageKey);
        if (saved === 'cards' || saved === 'table') {
            mode.value = saved;
        }
        watch(mode, (value) => localStorage.setItem(storageKey, value));
    });

    return mode;
}
