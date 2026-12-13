// Number/date formatting. Values arrive as exact decimal strings (money is
// BHD with 3 decimals); we only format for display and never do arithmetic
// that changes what is shown, except compaction which is labelled.

const cache = new Map();
function nf(locale, opts) {
    const key = locale + JSON.stringify(opts);
    if (!cache.has(key)) cache.set(key, new Intl.NumberFormat(locale, opts));
    return cache.get(key);
}

export function makeFormatter({ locale = 'en', currency = 'BHD' } = {}) {
    // Latin digits in both languages: finance teams here read 1,234.500, and
    // mixing digit systems inside one table is worse than either.
    const loc = locale === 'ar' ? 'ar-BH-u-nu-latn' : 'en-BH';

    function num(v) {
        if (v === null || v === undefined || v === '') return null;
        const n = typeof v === 'number' ? v : Number(v);
        return Number.isFinite(n) ? n : null;
    }

    function resolveFormat(format, column) {
        if (format && format !== 'auto') return format;
        switch (column?.type) {
            case 'money': return 'money';
            case 'percent': return 'percent';
            case 'integer': return 'integer';
            case 'decimal': return 'decimal';
            case 'date': return 'date';
            case 'datetime': return 'datetime';
            case 'boolean': return 'boolean';
            default: return 'raw';
        }
    }

    function value(v, format = 'auto', column = null) {
        const f = resolveFormat(format, column);
        if (v === null || v === undefined || v === '') return '—';
        const n = num(v);
        const precision = column?.precision;
        switch (f) {
            case 'money': {
                if (n === null) return String(v);
                const dp = precision ?? 3;
                return nf(loc, { minimumFractionDigits: dp, maximumFractionDigits: dp }).format(n);
            }
            case 'money_compact':
            case 'compact':
                if (n === null) return String(v);
                return Math.abs(n) < 10000
                    ? nf(loc, { maximumFractionDigits: 0 }).format(n)
                    : nf(loc, { notation: 'compact', maximumFractionDigits: 1 }).format(n);
            case 'percent':
                if (n === null) return String(v);
                return nf(loc, { maximumFractionDigits: precision ?? 1, minimumFractionDigits: 0 }).format(n) + '%';
            case 'integer':
                return n === null ? String(v) : nf(loc, { maximumFractionDigits: 0 }).format(n);
            case 'decimal':
                return n === null ? String(v) : nf(loc, { maximumFractionDigits: precision ?? 2 }).format(n);
            case 'date': return date(v);
            case 'datetime': return date(v, true);
            case 'boolean': return v === true || v === 1 || v === '1' || v === 'true' ? (locale === 'ar' ? 'نعم' : 'Yes') : (locale === 'ar' ? 'لا' : 'No');
            default: return String(v);
        }
    }

    function date(v, withTime = false) {
        const s = String(v);
        const d = new Date(/^\d{4}-\d{2}$/.test(s) ? s + '-01' : s);
        if (Number.isNaN(d.getTime())) return s;
        if (/^\d{4}-\d{2}$/.test(s)) {
            return new Intl.DateTimeFormat(loc, { month: 'short', year: 'numeric' }).format(d);
        }
        return new Intl.DateTimeFormat(loc, withTime
            ? { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }
            : { day: 'numeric', month: 'short', year: 'numeric' }).format(d);
    }

    /** Unit shown next to a figure (the currency code for money). */
    function unit(format, column) {
        const f = resolveFormat(format, column);
        if (f === 'money' || f === 'money_compact') return column?.currency || currency;
        return column?.unit || '';
    }

    /** Axis-tick formatter for charts: compact, no currency. */
    function axis(format, column) {
        const f = resolveFormat(format, column);
        return (v) => {
            if (f === 'percent') return value(v, 'percent', { precision: 0 });
            if (f === 'date' || f === 'raw') return value(v, f, column);
            return value(v, 'compact');
        };
    }

    return { value, date, num, unit, axis, resolveFormat, locale };
}

/** "higher_is_better" + a delta → positive/negative/neutral tone. */
export function deltaTone(delta, rule = 'higher_is_better') {
    if (delta === null || delta === 0 || rule === 'neutral') return 'neutral';
    const up = delta > 0;
    return (rule === 'lower_is_better' ? !up : up) ? 'positive' : 'negative';
}
