export const readableDate = (
    date: string | Date | undefined,
    opts?: { locale?: string; timeZone?: string },
): string => {
    if (!date) return '';
    const d = date instanceof Date ? date : new Date(date);
    if (Number.isNaN(d.getTime())) return 'Invalid date';
    return new Intl.DateTimeFormat(opts?.locale ?? 'en-GB', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
        timeZone: opts?.timeZone ?? 'UTC',
    }).format(d);
};


export const timeAgo = (
    date: Date | string | number,
    { compact = false }: { compact?: boolean } = {}
): string => {
    const now: number = Date.now();
    const then: number =
        date instanceof Date ? date.getTime() : Number(new Date(date));
    if (Number.isNaN(then)) return '';

    let diff: number = Math.floor((now - then) / 1000); // seconds

    // Future date handling
    if (diff < 0) {
        diff = Math.abs(diff);
        return format(diff, true, compact);
    }
    return format(diff, false, compact);

    function plural(n: number, word: string): string {
        return n === 1 ? `${n} ${word}` : `${n} ${word}s`;
    }

    type Unit = { name: string; sec: number; short: string };

    function format(
        seconds: number,
        future = false,
        compactStyle = false
    ): string {
        if (seconds < 5) return future ? 'in a few seconds' : 'just now';

        const units: Unit[] = [
            { name: 'year', sec: 365 * 24 * 3600, short: 'y' },
            { name: 'month', sec: 30 * 24 * 3600, short: 'mo' },
            { name: 'day', sec: 24 * 3600, short: 'd' },
            { name: 'hour', sec: 3600, short: 'h' },
            { name: 'minute', sec: 60, short: 'm' },
            { name: 'second', sec: 1, short: 's' },
        ];

        for (const u of units) {
            const value = Math.floor(seconds / u.sec);
            if (value >= 1) {
                if (compactStyle) {
                    // e.g. "2d" or "5m"
                    return future ? `in ${value}${u.short}` : `${value}${u.short} ago`;
                } else {
                    // e.g. "2 days ago" or "in 5 minutes"
                    const text = plural(value, u.name);
                    return future ? `in ${text}` : `${text} ago`;
                }
            }
        }
        return future ? 'in a few seconds' : 'just now';
    }
};


/**
 * Export an array of objects to CSV and trigger download (browser).
 *
 * @param {Array<Object>} data - Array of records/objects to export.
 * @param {Object} options
 * @param {string} [options.filename='export.csv']
 * @param {Array<string>} [options.headers] - header labels (same length as columns)
 * @param {Array<string|Function>} [options.columns] - keys or accessor functions to extract column values.
 *                  If omitted, columns are inferred from keys of first object (Object.keys()).
 * @param {string} [options.delimiter=',']
 * @param {boolean} [options.download=true] - if false, returns Blob instead of downloading.
 * @returns {Blob|undefined} Blob when download=false, otherwise undefined.
 **/
export const exportCSV = (data = [], {
    filename = 'export.csv',
    headers = null,
    columns = null,
    delimiter = ',',
    download = true,
} = {}) => {
    // Normalize data
    const rows = Array.isArray(data) ? data : [];

    // If no columns provided, infer from first row
    if (!columns || columns?.length === 0) {
        const first = rows[0] || {};
        columns = Object.keys(first);
    }

    // If headers not provided, default to columns (stringify)
    if (!headers || headers?.length === 0) {
        headers = columns.map(col => (typeof col === 'string' ? col : String(col)));
    }

    // Build CSV rows: first headers, then data rows
    const csvRows = [headers];

    for (const item of rows) {
        const row = columns.map(col => {
            let val;
            if (typeof col === 'function') {
                try {
                    val = col(item);
                } catch (e) {
                    val = '';
                }
            } else {
                val = item?.[col];
            }
            // Null/undefined -> empty string; ensure string
            return val == null ? '' : String(val);
        });
        csvRows.push(row);
    }

    // Escape cells and join
    const escaped = csvRows
        .map(r => r.map(c => `"${c.replace(/"/g, '""')}"`).join(delimiter))
        .join('\n');

    const blob = new Blob([escaped], { type: 'text/csv;charset=utf-8;' });

    if (!download) {
        return blob;
    }

    // Download in browser
    if (navigator && navigator.msSaveBlob) {
        // IE/Edge
        navigator.msSaveBlob(blob, filename);
        return;
    }

    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    // Append and click to support Firefox
    document.body.appendChild(a);
    a.click();
    a.remove();

    // Revoke after a short delay to ensure the download started
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
