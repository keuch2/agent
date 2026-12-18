const TIMEZONE = 'America/Asuncion';

export function formatDateTime(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString('es-PY', {
        timeZone: TIMEZONE,
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatTime(value: string | null): string {
    if (!value) {
        return '';
    }

    return new Date(value).toLocaleTimeString('es-PY', {
        timeZone: TIMEZONE,
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatDay(value: string | null): string {
    if (!value) {
        return '';
    }

    return new Date(value).toLocaleDateString('es-PY', {
        timeZone: TIMEZONE,
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
}

/** "hace 5 min", "ayer 14:30", "12/11 09:15" */
export function formatRelative(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);
    const minutes = Math.round((Date.now() - date.getTime()) / 60000);

    if (minutes < 1) {
        return 'recién';
    }

    if (minutes < 60) {
        return `hace ${minutes} min`;
    }

    if (minutes < 60 * 24) {
        return `hace ${Math.round(minutes / 60)} h`;
    }

    return date.toLocaleDateString('es-PY', {
        timeZone: TIMEZONE,
        day: '2-digit',
        month: '2-digit',
    });
}

export function formatNumber(value: number): string {
    return value.toLocaleString('es-PY');
}

export function formatPercent(part: number, total: number): string {
    return total === 0 ? '—' : `${Math.round((part / total) * 100)} %`;
}

export function formatDuration(ms: number | null): string {
    if (ms === null) {
        return '—';
    }

    const seconds = ms / 1000;

    return seconds < 60
        ? `${seconds.toLocaleString('es-PY', { maximumFractionDigits: 1 })} s`
        : `${(seconds / 60).toLocaleString('es-PY', { maximumFractionDigits: 1 })} min`;
}

/** AI credits, with at most one decimal: "1.234,5". */
export function formatCredits(value: number): string {
    return value.toLocaleString('es-PY', { maximumFractionDigits: 1 });
}

/** A calendar date (YYYY-MM-DD, no time zone) as "20/12/2026". */
export function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
}
