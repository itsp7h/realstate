// Information components: typeset text that sits on the canvas, plus the
// record views (profile, key/value) that sit in panels.
import { h, icon } from '../dom.js';
import { bulletList, fieldList, pill, severityTone, toneFor, colLabel, periodText } from './shared.js';

export default {
    heading: {
        render: (p) => {
            const lvl = Math.min(4, Math.max(2, p.level || 2));
            return h('div', { class: ['gx-heading', p.align === 'center' && 'is-center'] },
                p.eyebrow ? h('p', { class: 'gx-heading-kicker' }, icon(p.icon), p.eyebrow) : null,
                h(`h${lvl}`, { class: `gx-heading-text is-l${lvl}` }, p.text));
        },
    },

    executive_summary: {
        render: (p) => h('div', { class: 'gx-exec' },
            p.verdict ? pill(p.verdict.label, p.verdict.tone || 'neutral') : null,
            h('p', { class: 'gx-exec-headline' }, p.headline),
            p.body ? h('p', { class: 'gx-exec-body' }, p.body) : null,
            bulletList(p.points, 'gx-exec-points')),
    },

    rich_text: {
        // "text" is plain text with blank-line paragraphs — never HTML.
        render: (p) => h('div', { class: ['gx-prose', `is-${p.size || 'md'}`], style: p.columns > 1 ? { columnCount: Math.min(3, p.columns) } : null },
            String(p.text || '').split(/\n{2,}/).map((para) => h('p', {}, para))),
    },

    section_divider: {
        render: (p) => h('div', { class: 'gx-divider', role: 'separator' },
            p.number ? h('span', { class: 'gx-divider-num' }, p.number) : null,
            p.label ? h('span', { class: 'gx-divider-label' }, p.label) : null),
    },

    finding: {
        render: (p) => {
            const tone = severityTone[p.severity || 'info'];
            return h('div', { class: `gx-finding gx-tone-${tone}` },
                h('div', { class: 'gx-finding-head' },
                    icon(p.icon || (tone === 'negative' ? 'circle-exclamation' : 'magnifying-glass-chart'), 'gx-finding-ic'),
                    h('h3', { class: 'gx-finding-title' }, p.title),
                    p.severity && p.severity !== 'info' ? pill(cap(p.severity), tone) : null),
                p.text ? h('p', { class: 'gx-finding-text' }, p.text) : null,
                p.kind && p.kind !== 'fact' ? h('p', { class: 'gx-kind' }, kindLabel(p.kind)) : null,
                p.evidence?.length ? h('p', { class: 'gx-evidence' }, icon('link'), 'Based on: ', p.evidence.join(', ')) : null);
        },
    },

    recommendation: {
        render: (p) => h('div', { class: 'gx-reco' },
            h('div', { class: 'gx-reco-head' },
                icon('arrow-right-long', 'gx-reco-ic'),
                h('h3', { class: 'gx-reco-title' }, p.title),
                p.priority ? pill(`${cap(p.priority)} priority`, { high: 'negative', medium: 'warning', low: 'neutral' }[p.priority]) : null),
            p.text ? h('p', { class: 'gx-reco-text' }, p.text) : null,
            (p.owner || p.due) ? h('p', { class: 'gx-reco-meta' },
                p.owner ? h('span', {}, icon('user'), p.owner) : null,
                p.due ? h('span', {}, icon('calendar'), p.due) : null) : null),
    },

    callout: {
        render: (p) => h('div', { class: `gx-callout gx-tone-${p.tone || 'info'}`, role: p.tone === 'negative' ? 'note' : null },
            icon(p.icon || { positive: 'circle-check', negative: 'circle-exclamation', warning: 'triangle-exclamation', accent: 'star' }[p.tone] || 'circle-info', 'gx-callout-ic'),
            h('div', {}, p.title ? h('p', { class: 'gx-callout-title' }, p.title) : null, h('p', { class: 'gx-callout-text' }, p.text))),
    },

    evidence_reference: {
        allowEmpty: true,
        render: (p, f, ctx) => h('div', { class: 'gx-sources' }, icon('database'),
            h('div', {},
                h('p', { class: 'gx-sources-title' }, 'Sources'),
                h('ul', {}, (p.bindings || Object.keys(ctx.data)).map((b) => {
                    const fr = ctx.data[b];
                    return h('li', {}, fr?.meta?.title || ctx.def.data?.[b]?.title || b,
                        periodText(ctx, fr?.meta?.period) ? h('span', { class: 'gx-muted' }, `, ${periodText(ctx, fr.meta.period)}`) : null,
                        fr?.meta?.provenance === 'ai_supplied' ? h('span', { class: 'gx-muted' }, ' (AI-supplied)') : null);
                })),
                p.note ? h('p', { class: 'gx-muted' }, p.note) : null)),
    },

    methodology: {
        allowEmpty: true,
        render: (p, f, ctx) => h('details', { class: 'gx-method' },
            h('summary', {}, icon('flask'), 'How these figures were calculated'),
            p.text ? h('p', {}, p.text) : null,
            h('ul', {}, (p.bindings || Object.keys(ctx.data)).map((b) => {
                const m = ctx.data[b]?.meta || {};
                return m.calculation ? h('li', {}, h('strong', {}, m.title || b), ': ', m.calculation) : null;
            }))),
    },

    quote: {
        render: (p) => h('figure', { class: 'gx-quote' },
            h('blockquote', {}, p.text),
            p.attribution ? h('figcaption', {}, p.attribution, p.role ? h('span', { class: 'gx-muted' }, `, ${p.role}`) : null) : null),
    },

    // ── record views (bound to one row) ──────────────────────────────────
    profile_card: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            if (!row) return h('p', { class: 'gx-muted' }, 'No matching record.');
            const status = p.status_field ? row[p.status_field] : null;
            return h('div', { class: 'gx-profile' },
                h('div', { class: 'gx-profile-head' },
                    h('span', { class: 'gx-avatar', 'aria-hidden': 'true' }, p.icon ? icon(p.icon) : initials(row[p.name_field])),
                    h('div', {},
                        h('p', { class: 'gx-profile-name' }, row[p.name_field] ?? '—'),
                        p.subtitle_field ? h('p', { class: 'gx-muted' }, ctx.fmt.value(row[p.subtitle_field], 'auto', ctx.column(f, p.subtitle_field))) : null),
                    status !== null && status !== undefined ? pill(String(status).replace(/_/g, ' '), toneFor(status, p.status_tones)) : null),
                p.fields?.length ? fieldList(p.fields, row, f, ctx, 'gx-fields is-2') : null);
        },
    },

    entity_overview: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            if (!row) return h('p', { class: 'gx-muted' }, 'No matching record.');
            return h('div', { class: 'gx-entity' },
                h('div', { class: 'gx-entity-head' }, icon(p.icon || 'building', 'gx-entity-ic'),
                    h('div', {}, h('p', { class: 'gx-profile-name' }, row[p.name_field] ?? '—'),
                        p.descriptor_field ? h('p', { class: 'gx-muted' }, row[p.descriptor_field]) : null)),
                p.fields?.length ? fieldList(p.fields, row, f, ctx, 'gx-fields is-strip') : null);
        },
    },

    key_value: {
        render: (p, f, ctx) => fieldList(p.fields, ctx.pickRow(f, p.row), f, ctx, `gx-fields is-${Math.min(4, p.columns || 2)}`),
    },

    metadata_grid: {
        render: (p, f, ctx) => fieldList(p.fields, ctx.pickRow(f, p.row), f, ctx, `gx-fields is-meta is-${Math.min(4, p.columns || 3)}`),
    },

    contact_card: {
        render: (p, f, ctx) => {
            const r = ctx.pickRow(f, p.row) || {};
            const line = (ic, v, href) => v ? h('li', {}, icon(ic), href ? h('a', { href }, v) : v) : null;
            return h('div', { class: 'gx-contact' },
                p.name_field ? h('p', { class: 'gx-profile-name' }, r[p.name_field] ?? '—') : null,
                h('ul', {},
                    line('phone', r[p.phone_field], r[p.phone_field] ? `tel:${String(r[p.phone_field]).replace(/[^\d+]/g, '')}` : null),
                    line('envelope', r[p.email_field], /^[^@\s]+@[^@\s]+$/.test(r[p.email_field] || '') ? `mailto:${r[p.email_field]}` : null),
                    line('location-dot', r[p.address_field])));
        },
    },

    status_indicator: {
        render: (p, f, ctx) => {
            const v = ctx.pickRow(f, p.row)?.[p.value_field];
            const tone = toneFor(v, p.tones);
            return h('div', { class: `gx-status gx-tone-${tone}` },
                h('span', { class: 'gx-status-dot', 'aria-hidden': 'true' }),
                h('div', {}, h('p', { class: 'gx-label' }, p.label || colLabel(ctx, f, p.value_field)),
                    h('p', { class: 'gx-status-value' }, v === null || v === undefined ? '—' : String(v).replace(/_/g, ' '))));
        },
    },
};

function cap(s) { return String(s).charAt(0).toUpperCase() + String(s).slice(1); }
function initials(name) { return String(name || '?').split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase(); }
function kindLabel(k) {
    return { interpretation: 'Interpretation of the figures above', estimate: 'Estimate', forecast: 'Forecast, not a recorded result' }[k] || k;
}
