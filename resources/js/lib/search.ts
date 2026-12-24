const words = (text: string): string[] => text.toLowerCase().split(/[^\p{L}\p{N}-]+/u).filter(Boolean);

/**
 * Whether every word typed appears somewhere in the texts, in any order and ignoring punctuation, so
 * "rice 25" finds "Rice, 25 kg sack" and "25 rice" does too.
 */
export function matchesSearch(query: string, ...texts: (string | null | undefined)[]): boolean {
    const wanted = words(query);
    if (!wanted.length) return true;
    const haystack = words(texts.filter(Boolean).join(' '));
    return wanted.every((w) => haystack.some((h) => h.includes(w)));
}
