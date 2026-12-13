@push('styles')
<style>
/* AI reports pages. App tokens only; the one bold element is the navy
   "connect" panel, which borrows the report masthead (navy + one gold rule). */
/* Empty states written as icon + sentence: the icon sits above, the line wraps under it. */
.empty-state > i:first-child { display: block; margin: 0 auto var(--sp-3); font-size: var(--fs-2xl); color: var(--text-faint); }
.gxa-kind { display: inline-flex; align-items: center; gap: 6px; font-size: var(--fs-sm); color: var(--text-secondary); white-space: nowrap; }
.gxa-kind i { width: 14px; text-align: center; color: var(--text-muted); }
.gxa-title-cell { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.gxa-title-cell strong { font-weight: 600; color: var(--text-primary); }
.gxa-title-cell span { font-size: var(--fs-sm); color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 52ch; }
.gxa-fav { color: var(--accent); margin-inline-start: 6px; font-size: 11px; }
.gxa-live { display: inline-flex; align-items: center; gap: 6px; font-size: var(--fs-sm); white-space: nowrap; }
.gxa-live::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--text-faint); }
.gxa-live.is-live::before { background: var(--success); }
.gxa-num { font-variant-numeric: tabular-nums; color: var(--text-secondary); }

.gxa-connect {
    position: relative; overflow: hidden;
    background: var(--sidebar-bg); color: var(--text-sidebar-active);
    border-radius: var(--radius); padding: var(--sp-6) var(--sp-8) var(--sp-6);
}
.gxa-connect::after { content: ""; position: absolute; inset-inline: 0; bottom: 0; height: 3px; background: var(--accent); }
.gxa-connect h2 { margin: 0 0 var(--sp-1); font-size: var(--fs-lg); font-weight: 600; }
.gxa-connect p { margin: 0; color: var(--text-sidebar); max-width: 68ch; line-height: var(--lh-base); }
.gxa-connect dl { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: var(--sp-3) var(--sp-5); margin: var(--sp-5) 0 0; align-items: center; }
.gxa-connect dt { font-size: var(--fs-sm); color: var(--text-sidebar); }
.gxa-connect dd { margin: 0; display: flex; gap: var(--sp-2); align-items: center; min-width: 0; }
.gxa-secret {
    flex: 1; min-width: 0; padding: 9px 12px; border-radius: var(--radius-sm);
    background: color-mix(in srgb, var(--text-sidebar-active) 8%, transparent);
    border: 1px solid color-mix(in srgb, var(--text-sidebar-active) 16%, transparent);
    color: var(--text-sidebar-active); font-family: 'Fira Code', ui-monospace, monospace; font-size: 12.5px;
    overflow-x: auto; white-space: nowrap;
}
.gxa-secret.is-token { border-color: var(--accent); }
.gxa-copy {
    flex: none; height: 36px; padding: 0 var(--sp-4); border-radius: var(--radius-sm);
    border: 1px solid color-mix(in srgb, var(--text-sidebar-active) 24%, transparent);
    background: none; color: var(--text-sidebar-active); font: 500 var(--fs-sm) / 1 var(--font-body); cursor: pointer;
}
.gxa-copy:hover { background: var(--sidebar-hover); }
.gxa-copy:focus-visible { outline: var(--focus-outline); outline-offset: 2px; }
.gxa-once { margin-top: var(--sp-4) !important; font-size: var(--fs-sm); color: var(--accent) !important; display: flex; gap: var(--sp-2); align-items: baseline; }
.gxa-connect-steps { margin: var(--sp-5) 0 0; padding: 0; list-style: none; counter-reset: s; display: grid; gap: var(--sp-2); }
.gxa-connect-steps li { counter-increment: s; display: grid; grid-template-columns: 24px 1fr; gap: var(--sp-2); color: var(--text-sidebar); font-size: var(--fs-base); }
.gxa-connect-steps li::before { content: counter(s); font-weight: 600; color: var(--accent); font-variant-numeric: tabular-nums; }

.gxa-settings-flags { display: grid; gap: var(--sp-3); }
.gxa-flag { display: grid; grid-template-columns: auto 1fr; gap: 2px var(--sp-3); align-items: start; }
.gxa-flag input { margin-top: 3px; width: 16px; height: 16px; accent-color: var(--accent-strong); }
.gxa-flag label { font-weight: 600; color: var(--text-primary); cursor: pointer; }
.gxa-flag p { grid-column: 2; margin: 0; font-size: var(--fs-sm); color: var(--text-muted); }
.gxa-formats { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: var(--sp-2) var(--sp-5); }
.gxa-formats li { display: grid; grid-template-columns: 16px 1fr; gap: var(--sp-2); font-size: var(--fs-base); }
.gxa-formats li i { margin-top: 3px; }
.gxa-formats li.is-on i { color: var(--success); }
.gxa-formats li.is-off { color: var(--text-muted); }
.gxa-formats small { display: block; color: var(--text-muted); font-size: var(--fs-sm); }

[data-client-error][hidden] { display: none !important; }

@media (max-width: 720px) {
    .gxa-connect { padding: var(--sp-5); }
    .gxa-connect dl { grid-template-columns: minmax(0, 1fr); }
    .gxa-title-cell span { max-width: 28ch; }
}
</style>
@endpush
