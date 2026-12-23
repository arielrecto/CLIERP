export function formatDate(iso: string, timeZone = 'Asia/Manila'): string {
    return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone }).format(new Date(iso));
}

export function formatDateTime(iso: string, timeZone = 'Asia/Manila'): string {
    return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone }).format(new Date(iso));
}

export function formatMoney(amount: number, currency = 'PHP'): string {
    return new Intl.NumberFormat('en-PH', { style: 'currency', currency, minimumFractionDigits: 2 }).format(amount);
}

// Words that are written in capitals wherever they appear (tax and document terms).
const ACRONYMS = new Set(['vat', 'ewt', 'tin', 'bir', 'fifo', 'lifo', 'coa', 'po', 'so', 'rfq', 'php', 'sss', 'hdmf']);
export const label = (snake: string): string =>
    snake.split('_').map((w, i) => (ACRONYMS.has(w.toLowerCase()) ? w.toUpperCase() : i === 0 ? w.charAt(0).toUpperCase() + w.slice(1) : w)).join(' ');
