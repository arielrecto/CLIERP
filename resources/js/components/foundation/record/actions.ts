/**
 * One choice in a record's ⋮ menu. Forward steps (Submit, Approve, Post) stay as buttons by the status; the
 * menu holds the rest: cancel, reject, decline, close. Delete is added by the menu itself, last and in red.
 */
export type RecordAction = {
    label: string;
    testid: string;
    run: () => void;
    /** Shown in red (the confirm button too). */
    danger?: boolean;
    /** When set, the choice asks this question first and runs only once the user confirms. */
    confirm?: string;
    /** Leave the choice out of the menu when false (so pages can list every action with its rule). */
    when?: boolean;
};
