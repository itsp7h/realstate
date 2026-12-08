@push('styles')
<style>
/* Playground. App tokens only. The one bold element is the verdict band over
   the preview (navy + one gold rule, the same language as the connect panel);
   samples, editor and catalog stay quiet. */
.gxp-muted { color: var(--text-muted); font-weight: 400; }

/* Samples: two plain lists, not a card grid. */
.gxp-samples {
    display: grid; grid-template-columns: minmax(200px, 0.8fr) minmax(0, 1fr) minmax(0, 1fr); gap: var(--sp-6);
    background: var(--card-bg); border: 1px solid var(--card-border); border-radius: var(--card-radius);
    padding: var(--sp-6); margin-bottom: var(--section-gap-sm);
}
.gxp-samples-intro h2 { margin: 0 0 var(--sp-2); font-size: var(--fs-lg); font-weight: 600; color: var(--text-primary); }
.gxp-samples-intro p { margin: 0; color: var(--text-secondary); line-height: var(--lh-base); max-width: 36ch; }
.gxp-sample-group h3 { margin: 0 0 var(--sp-2); font-size: var(--fs-sm); font-weight: 600; color: var(--text-muted); }
.gxp-sample-group ul { list-style: none; margin: 0; padding: 0; border-top: 1px solid var(--row-border); }
.gxp-sample {
    display: grid; gap: 2px; padding: var(--sp-3) var(--sp-3) var(--sp-3) var(--sp-4); border-bottom: 1px solid var(--row-border);
    text-decoration: none; color: inherit; position: relative;
    transition: background var(--dur-fast) var(--ease-out);
}
.gxp-sample:hover { background: var(--row-hover); }
.gxp-sample:focus-visible { outline: var(--focus-outline); outline-offset: -2px; }
.gxp-sample.is-current::before { content: ""; position: absolute; inset-block: 8px; inset-inline-start: 0; width: 3px; border-radius: 2px; background: var(--accent); }
.gxp-sample-title { font-weight: 600; color: var(--text-primary); }
.gxp-sample-desc { font-size: var(--fs-sm); color: var(--text-muted); line-height: var(--lh-snug); }
.gxp-lang { font-weight: 500; font-size: var(--fs-xs); color: var(--text-secondary); margin-inline-start: var(--sp-2); }

/* Bench: editor beside preview. */
.gxp-bench { display: grid; grid-template-columns: minmax(320px, 2fr) minmax(0, 3fr); gap: var(--sp-5); margin-bottom: var(--section-gap-sm); align-items: start; }
.gxp-editor {
    display: flex; flex-direction: column; gap: var(--sp-3);
    background: var(--card-bg); border: 1px solid var(--card-border); border-radius: var(--card-radius); padding: var(--sp-5);
    position: sticky; top: var(--sp-4);
}
.gxp-editor-head { display: flex; justify-content: space-between; align-items: baseline; gap: var(--sp-3); }
.gxp-editor-head label { font-weight: 600; color: var(--text-primary); }
.gxp-size { font-size: var(--fs-xs); font-variant-numeric: tabular-nums; }
.gxp-code {
    width: 100%; min-height: 420px; height: 56vh; resize: vertical; tab-size: 2;
    font-family: 'Fira Code', ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; line-height: 1.55;
    padding: var(--sp-3) var(--sp-4); border-radius: var(--radius-sm);
    border: 1px solid var(--input-border); background: var(--input-bg); color: var(--text-primary);
}
.gxp-code:focus { outline: none; border-color: var(--input-focus); box-shadow: var(--focus-ring); }
.gxp-code[aria-invalid="true"] { border-color: var(--danger); }
.gxp-help { margin: 0; font-size: var(--fs-sm); color: var(--text-muted); line-height: var(--lh-snug); }
.gxp-help kbd { font: inherit; font-size: var(--fs-xs); padding: 1px 5px; border: 1px solid var(--border-control); border-radius: 4px; background: var(--page-bg-alt); }
.gxp-actions { display: flex; flex-wrap: wrap; gap: var(--sp-2); }
.gxp-save { margin-inline-start: auto; }

.gxp-diag { border-top: 1px solid var(--row-border); padding-top: var(--sp-3); }
.gxp-diag h3 { margin: 0 0 var(--sp-2); font-size: var(--fs-sm); font-weight: 600; color: var(--text-primary); }
.gxp-diag ol { margin: 0; padding: 0; list-style: none; display: grid; gap: var(--sp-2); max-height: 260px; overflow: auto; }
.gxp-diag li { display: grid; grid-template-columns: 16px minmax(0, 1fr); gap: var(--sp-2); font-size: var(--fs-sm); line-height: var(--lh-snug); color: var(--text-secondary); }
.gxp-diag li i { margin-top: 3px; }
.gxp-diag li.is-error i { color: var(--danger); }
.gxp-diag li.is-warning i { color: var(--warning); }
.gxp-diag li.is-info i { color: var(--info); }
.gxp-diag code { display: block; font-family: 'Fira Code', ui-monospace, monospace; font-size: 11.5px; color: var(--text-muted); overflow-wrap: anywhere; }

/* Preview. */
.gxp-preview { min-width: 0; display: flex; flex-direction: column; border-radius: var(--card-radius); overflow: hidden; border: 1px solid var(--card-border); background: var(--card-bg); }
.gxp-verdict {
    position: relative; background: var(--sidebar-bg); color: var(--text-sidebar-active);
    padding: var(--sp-4) var(--sp-6) calc(var(--sp-4) + 3px);
}
.gxp-verdict::after { content: ""; position: absolute; inset-inline: 0; bottom: 0; height: 3px; background: var(--accent); transition: background var(--dur-base) var(--ease-out); }
.gxp-verdict[data-state="invalid"]::after { background: var(--danger); }
.gxp-verdict[data-state="busy"]::after { background: color-mix(in srgb, var(--accent) 45%, transparent); }
.gxp-verdict-line { margin: 0; font-size: var(--fs-lg); font-weight: 600; line-height: var(--lh-tight); }
.gxp-verdict-meta { margin: var(--sp-1) 0 0; font-size: var(--fs-sm); color: var(--text-sidebar); }
.gxp-verdict-meta strong { color: var(--accent); font-weight: 600; }

.gxp-toolbar { display: flex; flex-wrap: wrap; gap: var(--sp-2) var(--sp-4); align-items: center; padding: var(--sp-3) var(--sp-5); border-bottom: 1px solid var(--row-border); }
.gxp-seg { display: inline-flex; border: 1px solid var(--border-control); border-radius: var(--radius-sm); overflow: hidden; }
.gxp-seg button, .gxp-tool {
    height: var(--h-control-sm); padding: 0 var(--sp-3); border: 0; background: none; cursor: pointer;
    font: 500 var(--fs-sm) / 1 var(--font-body); color: var(--text-secondary); display: inline-flex; align-items: center; gap: 6px;
}
.gxp-seg button + button { border-inline-start: 1px solid var(--border-control); }
.gxp-seg button[aria-pressed="true"] { background: var(--tone-accent-bg); color: var(--text-primary); }
.gxp-seg button:hover, .gxp-tool:hover:not(:disabled) { color: var(--text-primary); }
.gxp-seg button:focus-visible, .gxp-tool:focus-visible { outline: var(--focus-outline); outline-offset: -2px; }
.gxp-tool { border: 1px solid var(--border-control); border-radius: var(--radius-sm); margin-inline-start: auto; }
.gxp-tool:disabled { opacity: .45; cursor: default; }
.gxp-seg[hidden] { display: none; }

.gxp-stage { background: var(--page-bg-alt); min-height: 520px; padding: var(--sp-5); overflow: auto; }
.gxp-stage.is-deck { container: gx / inline-size; padding: 0; height: 72vh; min-height: 560px; display: flex; }
.gxp-stage.is-deck > * { flex: 1; min-width: 0; }
.gxp-frame { container: gx / inline-size; margin-inline: auto; transition: max-width var(--dur-base) var(--ease-out); background: var(--page-bg); border-radius: var(--radius); box-shadow: var(--shadow-sm); padding: var(--sp-5); }
.gxp-frame.is-narrow { border: 1px solid var(--card-border); }
.gxp-empty { height: 100%; min-height: 480px; display: grid; place-content: center; justify-items: center; gap: var(--sp-3); color: var(--text-muted); text-align: center; }
.gxp-empty i { font-size: 28px; color: var(--text-faint); }
.gxp-empty p { margin: 0; max-width: 40ch; }

/* Catalog. */
.gxp-catalog-head { padding: var(--sp-5) var(--sp-5) 0; }
.gxp-catalog-head h2 { margin: 0 0 var(--sp-1); font-size: var(--fs-lg); font-weight: 600; color: var(--text-primary); }
.gxp-catalog-head p { margin: 0; }
.gxp-catalog-body.has-detail { display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, 380px); }
.gxp-type { font-family: 'Fira Code', ui-monospace, monospace; font-size: 11.5px; color: var(--text-secondary); }
.gxp-catalog tr.is-selected td { background: var(--tone-accent-bg); }
.gxp-spec { border-inline-start: 1px solid var(--row-border); padding: var(--sp-5); font-size: var(--fs-base); color: var(--text-secondary); line-height: var(--lh-base); max-height: 720px; overflow: auto; }
.gxp-spec-head { display: flex; justify-content: space-between; gap: var(--sp-3); align-items: start; margin-bottom: var(--sp-3); }
.gxp-spec h3 { margin: 0; font-size: var(--fs-md); font-weight: 600; color: var(--text-primary); }
.gxp-spec h4 { margin: var(--sp-5) 0 var(--sp-2); font-size: var(--fs-sm); font-weight: 600; color: var(--text-primary); }
.gxp-spec p { margin: 0 0 var(--sp-2); }
.gxp-close { display: grid; place-items: center; width: 32px; height: 32px; border-radius: var(--radius-sm); color: var(--text-muted); }
.gxp-close:hover { background: var(--row-hover); color: var(--text-primary); }
.gxp-close:focus-visible { outline: var(--focus-outline); }
.gxp-props { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: var(--sp-2) var(--sp-4); margin: 0; font-size: var(--fs-sm); }
.gxp-props dt code { font-family: 'Fira Code', ui-monospace, monospace; font-size: 11.5px; color: var(--text-primary); }
.gxp-props dd { margin: 0; }
.gxp-req { display: block; font-size: var(--fs-xs); color: var(--accent-strong); }
.gxp-enum { display: block; color: var(--text-muted); font-size: var(--fs-xs); margin-top: 2px; }
.gxp-uses { margin: 0; padding-inline-start: var(--sp-5); }

@media (max-width: 1200px) {
    .gxp-samples { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .gxp-samples-intro { grid-column: 1 / -1; }
    .gxp-bench { grid-template-columns: minmax(0, 1fr); }
    .gxp-editor { position: static; }
    .gxp-code { height: 40vh; }
}
@media (max-width: 900px) {
    .gxp-catalog-body.has-detail { grid-template-columns: minmax(0, 1fr); }
    .gxp-spec { border-inline-start: 0; border-top: 1px solid var(--row-border); }
}
@media (max-width: 720px) {
    .gxp-samples { grid-template-columns: minmax(0, 1fr); padding: var(--sp-5); }
    .gxp-toolbar { padding: var(--sp-3); }
    .gxp-tool { margin-inline-start: 0; }
    .gxp-stage { padding: var(--sp-3); }
}
@media (prefers-reduced-motion: reduce) {
    .gxp-frame, .gxp-sample, .gxp-verdict::after { transition: none; }
}
</style>
@endpush
