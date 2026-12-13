// Component registry. Each family module exports { type: { render(props, frame, ctx, comp), allowEmpty? } }.
// render returns a Node; work that needs layout (charts) registers ctx.onMount.
import info from './info.js';
import metric from './metric.js';
import charts from './charts.js';
import structure from './structure.js';
import data from './data.js';
import slide from './slide.js';

export const COMPONENTS = { ...info, ...metric, ...charts, ...structure, ...data, ...slide };
