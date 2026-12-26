export function title(value?: string | null): string {
    return String(value || '').replaceAll('_', ' ');
}

export function formatDate(value?: string | null): string {
    if (!value) return '-';
    const isoMatch = String(value).match(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})/);
    if (isoMatch) {
        return `${isoMatch[1]} ${isoMatch[2]}`;
    }
    return String(value);
}

export function displayValue(value: unknown): string {
    if (Array.isArray(value) || (value && typeof value === 'object')) {
        return JSON.stringify(value, null, 2);
    }
    if (typeof value === 'string') {
        const isoMatch = value.match(/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})/);
        if (isoMatch) {
            return `${isoMatch[1]} ${isoMatch[2]}`;
        }
    }
    return String(value ?? '');
}

export function dataItems(payload: any): any[] {
    return Array.isArray(payload?.data) ? payload.data : [];
}

export function dataRecord(payload: any): Record<string, any> {
    return payload?.data || payload?.record || {};
}

export function navigate(path: string): void {
    window.history.pushState({}, '', path);
    window.dispatchEvent(new PopStateEvent('popstate'));
}

function toLocalDateString(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export function getTodayDateString(): string {
    return toLocalDateString(new Date());
}

export function getMonthRange(date = new Date()): { startDate: string; endDate: string } {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const startDate = `${year}-${month}-01`;
    const lastDay = new Date(year, date.getMonth() + 1, 0).getDate();
    const endDate = `${year}-${month}-${String(lastDay).padStart(2, '0')}`;
    return { startDate, endDate };
}

export function getLastDaysRange(days: number): { startDate: string; endDate: string } {
    const end = new Date();
    const start = new Date();
    start.setDate(end.getDate() - (days - 1));
    return {
        startDate: toLocalDateString(start),
        endDate: toLocalDateString(end),
    };
}

export function formatCurrency(value?: number | string | null, currency = 'IDR'): string {
    const num = Number(value || 0);
    if (Number.isNaN(num)) return String(value ?? '-');
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency,
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    }).format(num);
}
