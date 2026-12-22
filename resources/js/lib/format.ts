export function formatDate(iso: string, timeZone = 'Asia/Manila'): string {
    return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone }).format(new Date(iso));
}

export function formatDateTime(iso: string, timeZone = 'Asia/Manila'): string {
    return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone }).format(new Date(iso));
}

export function formatMoney(amount: number, currency = 'PHP'): string {
    return new Intl.NumberFormat('en-PH', { style: 'currency', currency, minimumFractionDigits: 2 }).format(amount);
}

export const label = (snake: string): string => snake.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
