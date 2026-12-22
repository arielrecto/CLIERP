import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Mirrors the server's role check so the UI can hide actions the user cannot perform. The server still enforces every rule. */
export function can(granted: string[], permission: string): boolean {
    return granted.some(
        (g) =>
            g === '*' ||
            g === permission ||
            (g.endsWith('.*') && permission.startsWith(g.slice(0, -1))),
    );
}

export function usePermissions() {
    const page = usePage();
    const granted = computed(() => page.props.foundation?.permissions ?? []);

    return { can: (permission: string) => can(granted.value, permission) };
}
