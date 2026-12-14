export function formatCurrency(value) {
    const number = Number(value ?? 0);
    const safeNumber = Number.isFinite(number) ? number : 0;
    const fractionDigits = Number.isInteger(safeNumber) ? 0 : 2;

    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: fractionDigits,
        maximumFractionDigits: 2,
    }).format(safeNumber);
}

export function toCents(value) {
    const number = Number(value ?? 0);

    return Number.isFinite(number) ? Math.round(number * 100) : 0;
}

export function formatDate(value) {
    if (!value) return '-';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

export function formatDateOnly(value) {
    if (!value) return '-';
    const date = new Date(`${value}T00:00:00`);
    if (Number.isNaN(date.getTime())) return value;
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(date);
}

export function todayDate() {
    // Use the browser's local calendar date; toISOString() reports UTC and is
    // wrong for Indonesian users during 00:00–06:59 WIB.
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export function monthStartDate() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    return `${year}-${month}-01`;
}
