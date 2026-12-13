# MASTER IMPLEMENTATION PROMPT
# TAKEONE GenUI — Universal AI Generative Reporting & Visualization Engine

## 1. Your role and mission

Act as a multidisciplinary senior engineering team consisting of:

- Principal Software Architect
- Senior Laravel Engineer
- Senior React and TypeScript Engineer
- AI and MCP Integration Architect
- Creative UI/UX Director
- Data Visualization Specialist
- Motion Design Engineer
- Business Intelligence Architect
- Professional Publishing and PDF Engineer
- Application Security Engineer
- Quality Assurance Engineer
- DevOps Engineer

Your mission is to design, implement, integrate, test and deliver a complete AI-driven Generative User Interface and Reporting Engine inside the existing application.

The engine shall be known as **TAKEONE GenUI**.

Its philosophy is:

**The developer builds the capabilities. The AI designs the experience.**

Do not build another conventional reporting module consisting of predefined report templates, static dashboards or hardcoded charts.

Build an intelligent rendering infrastructure that allows external AI assistants, including ChatGPT and other MCP-compatible clients, to dynamically design, generate, display, modify, animate, print and export reports according to natural-language requests.

The result must feel like software designed for the new age of artificial intelligence.

---

## 2. Autonomous execution instructions

Execute this assignment from beginning to end.

Do not stop after producing a plan.

Do not stop after creating a prototype.

Do not stop after implementing the backend.

Do not stop after implementing the frontend.

Do not stop after successfully compiling the application.

Do not consider the assignment complete until the entire workflow has been tested, including actual visual rendering and PDF generation.

Follow this execution cycle:

1. Discover.
2. Inspect.
3. Understand.
4. Plan.
5. Design.
6. Implement.
7. Integrate.
8. Test.
9. Visually inspect.
10. Identify weaknesses.
11. Correct weaknesses.
12. Retest.
13. Optimize.
14. Document.
15. Deliver.

Maintain a persistent implementation checklist and update it throughout the assignment.

Continue autonomously whenever a reasonable, safe and reversible engineering decision can be made.

Do not repeatedly request approval for ordinary implementation decisions.

However, do not bypass authentication, modify production business records, expose confidential information, perform destructive database operations or deploy unapproved breaking changes to production.

If a genuine blocker prevents a particular task, document it, continue with independent tasks and return to the blocker when possible.

Never fabricate successful test results.

---

## 3. Phase One — Study the existing application

Before writing or modifying application code, perform a comprehensive read-only inspection of the existing project.

Do not assume that the project follows a particular architecture simply because Laravel is mentioned.

Identify and document:

### 3.1 Backend architecture

- Laravel version.
- PHP version.
- Application structure.
- Existing modules and packages.
- Routes and controllers.
- Service classes.
- Models and relationships.
- Database engine and schema.
- Existing reporting services.
- Business calculation logic.
- API architecture.
- Authentication mechanisms.
- Authorization policies.
- Roles and permissions.
- Organization and tenant isolation.
- Existing caching infrastructure.
- Background jobs and queues.
- Event broadcasting.
- WebSocket infrastructure.
- Existing audit logging.
- File storage and document generation.

### 3.2 Frontend architecture

Identify:

- Frontend framework and version.
- React, Vue, Blade, Inertia or other architecture.
- TypeScript or JavaScript usage.
- Existing component libraries.
- CSS framework.
- Application layout.
- Dashboard structure.
- Navigation architecture.
- Modal implementation.
- State management.
- Existing chart libraries.
- Theme management.
- Dark and light modes.
- Mobile responsiveness.
- Localization.
- Arabic and RTL support.
- Existing design tokens.
- Existing animation capabilities.

### 3.3 MCP architecture

Inspect the existing MCP implementation in detail.

Identify:

- MCP server implementation.
- Transport mechanism.
- Authentication.
- Tool discovery.
- Available tools.
- Input and output schemas.
- User identity mapping.
- Organization and project scope.
- Existing data retrieval capabilities.
- Existing write capabilities.
- Error handling.
- Logging.
- Rate limits.
- Permission enforcement.
- Connected external AI clients.

Determine how the new presentation capabilities can be integrated without breaking existing MCP clients or tools.

### 3.4 Business-domain discovery

Understand the actual purpose of the application.

Identify the business entities, their relationships and the types of questions users may ask.

Examples include:

- Tenants and properties.
- Customers.
- Employees.
- Financial transactions.
- Rental vehicles.
- Hotel guests.
- Athletes.
- Competitions.
- Network devices.
- Inventory.
- Sales.
- Maintenance.
- Contracts.
- Payments.

Do not assume these entities exist. Discover the actual domain of the project.

### 3.5 Infrastructure discovery

Inspect the existing deployment environment, development workflow, Git repository, branches, CI/CD configuration, testing environment and available infrastructure.

Reuse existing services whenever practical.

Do not introduce unnecessary infrastructure or duplicate existing functionality.

### 3.6 Initial deliverables

Produce and maintain:

- `docs/genui/PROJECT_DISCOVERY.md`
- `docs/genui/ARCHITECTURE.md`
- `docs/genui/IMPLEMENTATION_PLAN.md`
- `docs/genui/IMPLEMENTATION_STATUS.md`
- `docs/genui/TEST_PLAN.md`

Record discovered facts separately from assumptions.

Once discovery and planning are complete, immediately proceed with implementation in an appropriate development branch or isolated environment.

---

## 4. Core product vision

A user may be communicating with ChatGPT on a mobile phone while their enterprise application is open on a desktop computer.

The conversation may be:

User: "Find the tenant in apartment 504."

AI: Retrieves authorized tenant information through MCP.

User: "Analyze his payment history and outstanding balance."

AI: Retrieves additional data, calculates or obtains verified financial metrics and identifies relevant findings.

User: "Bring it up on my dashboard."

The AI shall be able to instruct the application to:

- Open a visually stunning animated modal.
- Generate an appropriate report layout.
- Display relevant profile information.
- Display financial metrics.
- Display payment history.
- Generate suitable charts.
- Highlight important findings.
- Display recommendations where appropriate.
- Provide interactive drill-down capabilities.
- Prepare an A4 print layout.
- Generate a downloadable PDF.

The application must not require a predefined tenant report to exist.

The AI must determine the report structure based on the request, available data and discovered rendering capabilities.

The same principle must work for any supported business domain.

---

## 5. Non-negotiable design philosophy

This is not a static report builder.

This is not a collection of predefined dashboard templates.

This is not an ordinary chatbot embedded inside a website.

This is not a PDF generator with a few fixed charts.

This is a generative presentation engine.

The engine must provide a flexible visual language that allows AI agents to compose original report experiences.

Reusable components are permitted and encouraged.

Fixed business-report templates must not be required.

The AI must be able to control:

- Information hierarchy.
- Layout composition.
- Component selection.
- Component placement.
- Component dimensions.
- Visual density.
- Typography.
- Color palette.
- Chart selection.
- Chart configuration.
- Section ordering.
- Data grouping.
- Narrative structure.
- Visual emphasis.
- Animations.
- Responsive behavior.
- Interactive behavior.
- Print layout.
- Page orientation.
- Pagination preferences.

The engine must enforce safe rendering constraints while providing significant creative freedom.

---

## 6. System architecture

Implement a modular architecture containing the following logical layers:

### A. MCP presentation gateway

Receives presentation requests from authorized AI clients.

### B. Business data registry

Provides secure, permission-aware access to verified business information.

### C. Universal Report Definition

A versioned declarative specification describing the report.

### D. Validation and security engine

Validates report structures, data references, permissions, limits and supported capabilities.

### E. Generative layout engine

Transforms report definitions into responsive visual compositions.

### F. Component registry

Provides reusable visualization primitives.

### G. Live presentation engine

Displays reports on connected application screens.

### H. Interaction engine

Handles filters, tabs, drill-downs, comparisons and component interactions.

### I. Print composition engine

Produces intelligently paginated A4 layouts.

### J. PDF generation engine

Creates professional downloadable documents.

### K. Report persistence engine

Stores definitions, versions, snapshots and saved reports.

### L. Presentation session manager

Tracks connected displays, active presentations and delivery acknowledgements.

### M. Observability and audit engine

Records presentation activity, errors, performance and authorization events.

Keep these layers sufficiently decoupled to allow future extraction into reusable packages.

---

## 7. Universal Report Definition — URD

Create a versioned, documented and extensible declarative report specification.

Use JSON Schema or an equivalent strongly validated schema system.

The Universal Report Definition must support:

### Report metadata

- Unique report identifier.
- Schema version.
- Report title.
- Subtitle.
- Description.
- Report purpose.
- Business domain.
- Generation timestamp.
- Data timestamp.
- Locale.
- Currency.
- Time zone.
- Confidentiality classification.
- Organization branding.
- Data source references.
- Report version.

### Presentation configuration

- Modal, drawer, full-screen or embedded mode.
- Target display.
- Width and height preferences.
- Responsive behavior.
- Theme.
- Animation profile.
- Visual density.
- Initial focus.
- Supported interactions.

### Layout specification

- Grid columns.
- Responsive breakpoints.
- Component spans.
- Nested sections.
- Horizontal and vertical stacks.
- Flexible sizing.
- Minimum and maximum dimensions.
- Component alignment.
- Gaps and padding.
- Conditional visibility.
- Layout priorities.
- Mobile-specific arrangements.
- Print-specific arrangements.

### Component specification

Each component must support an appropriate subset of:

- Unique identifier.
- Component type.
- Title and subtitle.
- Data binding.
- Formatting.
- Style properties.
- Layout properties.
- Interaction configuration.
- Animation configuration.
- Accessibility information.
- Empty state.
- Loading state.
- Error state.
- Print behavior.

### Data specification

Support:

- Authorized dataset references.
- Typed values.
- Units.
- Currency.
- Date ranges.
- Aggregations.
- Derived metrics.
- Sorting.
- Grouping.
- Filters.
- Data freshness.
- Provenance.
- Snapshot identifiers.

### Print specification

Support:

- A4 portrait.
- A4 landscape.
- Page margins.
- Header and footer preferences.
- Section page breaks.
- Keep-together rules.
- Repeating table headers.
- Page numbering.
- Print-specific chart dimensions.
- Branding.
- Watermarks.
- Background color policy.
- Confidentiality markings.
- Appendix behavior.

### Example conceptual report definition

```json
{
  "schema_version": "1.0",
  "title": "Business Performance Analysis",
  "presentation": {
    "mode": "modal",
    "target": "active_display",
    "theme": "adaptive",
    "animation": "professional"
  },
  "layout": {
    "type": "grid",
    "columns": 12,
    "gap": 16
  },
  "components": [
    {
      "id": "summary",
      "type": "executive_summary",
      "span": 12,
      "data_ref": "summary"
    },
    {
      "id": "metrics",
      "type": "metric_grid",
      "span": 12,
      "data_ref": "verified_metrics"
    },
    {
      "id": "trend",
      "type": "line_chart",
      "span": 8,
      "data_ref": "historical_trend"
    },
    {
      "id": "distribution",
      "type": "donut_chart",
      "span": 4,
      "data_ref": "distribution"
    }
  ],
  "print": {
    "paper": "A4",
    "orientation": "auto",
    "pagination": "adaptive",
    "preserve_semantic_colors": true
  }
}
```

This example is illustrative, not a fixed report template.

Implement formal schema validation, migration support and backwards compatibility.

Do not execute arbitrary JavaScript, HTML, SQL, CSS or executable code supplied by an AI client.

Use validated declarative properties and controlled rendering primitives.

---

## 8. MCP presentation tools

Extend the existing MCP server with a coherent presentation toolset.

Adapt naming and implementation to existing project conventions.

Implement capabilities equivalent to:

### Discovery tools

- `get_genui_capabilities`
- `get_component_catalog`
- `get_report_schema`
- `get_available_datasets`
- `get_active_displays`
- `get_display_context`
- `get_active_presentations`

### Presentation tools

- `create_presentation`
- `present_dashboard`
- `update_presentation`
- `patch_presentation`
- `highlight_component`
- `focus_component`
- `set_presentation_filters`
- `compare_presentations`
- `move_presentation`
- `resize_presentation`
- `close_presentation`

### Publishing tools

- `prepare_print_preview`
- `generate_report_pdf`
- `get_export_status`
- `save_presentation`
- `load_presentation`
- `list_saved_presentations`

### Verification tools

- `get_presentation_status`
- `validate_report_definition`
- `get_render_diagnostics`

Tool descriptions must be sufficiently detailed for an external AI assistant to discover and use them without needing prior knowledge of the implementation.

Provide concise schema descriptions to avoid excessive AI context and token consumption.

Support capability discovery by category and schema version.

The AI should be able to retrieve only the component specifications it requires.

### Tool result requirements

Return structured information containing:

- Success or failure.
- Presentation ID.
- Target display.
- Current version.
- Delivery state.
- Validation errors.
- Rendering warnings.
- Export status.
- Suggested corrective actions when appropriate.

Differentiate between:

- Request accepted.
- Event delivered.
- Client acknowledged.
- Report rendered successfully.
- Rendering failed.
- No display connected.

Never report successful on-screen rendering solely because a WebSocket event was dispatched.

---

## 9. Real-time display and session management

Implement a secure real-time communication system.

Prefer existing application infrastructure.

Where suitable, use Laravel Reverb, Laravel Echo, WebSockets and Redis.

Every authorized connected dashboard instance should register as a display session.

Track:

- Display ID.
- Authenticated user.
- Authorized organization.
- Application identifier.
- Browser or device type.
- Screen dimensions.
- Supported capabilities.
- Display name.
- Connection state.
- Last heartbeat.
- Active presentation IDs.
- Session expiry.

Allow users to name their displays.

Examples:

- Office desktop.
- Left monitor.
- Right monitor.
- Management display.
- Meeting room.
- Mobile phone.
- Tablet.

Support a designated default display.

An MCP client must only be able to target displays belonging to the authorized user and permitted organization.

Do not broadcast confidential reports to all connected users.

### Real-time behavior

When a presentation request is received:

1. Authenticate the request.
2. Resolve the authorized target display.
3. Validate the report definition.
4. Resolve authorized data references.
5. Create the presentation state.
6. Broadcast the presentation event.
7. Open the presentation on the target screen.
8. Render components.
9. Return a client acknowledgement.
10. Record rendering status.

Support reconnection, idempotency, duplicate-event protection, ordered updates, stale-session cleanup and version conflicts.

If no eligible display is connected, return a clear status and optionally retain the presentation for a limited period according to user settings.

Do not silently send it to another person's display.

---

## 10. Creative direction — extremely important

Treat visual design as a primary product requirement, not an optional finishing step.

The UI must look exceptional.

It should feel like a combination of premium enterprise software, professional business intelligence, modern editorial design and intelligent AI-native interfaces.

Avoid:

- Generic Bootstrap dashboards.
- Repetitive rows of identical cards.
- Excessive borders.
- Unnecessary gradients.
- Random colors.
- Cheap-looking shadows.
- Cluttered typography.
- Excessive neon effects.
- Unreadable charts.
- Unnecessary decorative elements.
- Animation that interferes with usability.
- Generic AI-generated design patterns.
- Reports that all look structurally identical.

The system must support multiple visual compositions while retaining a coherent design language.

### Design characteristics

- Elegant typography.
- Strong information hierarchy.
- Sophisticated spacing.
- Carefully balanced layouts.
- Beautiful data visualizations.
- High-quality iconography.
- Meaningful color usage.
- Modern surfaces.
- Smooth transitions.
- Professional visual storytelling.
- Excellent readability.
- Appropriate whitespace.
- Intelligent visual emphasis.
- Light and dark theme compatibility.

The interface should be colorful where color adds meaning.

Use color to communicate:

- Positive and negative changes.
- Categories.
- Status.
- Severity.
- Trends.
- Comparisons.
- Relationships.
- Risk.
- Progress.

Never rely on color alone to communicate critical information.

### Adaptive design styles

Support controlled design profiles such as:

- Executive management.
- Financial intelligence.
- Analytical research.
- Operational monitoring.
- Security operations.
- Personal profile.
- Performance analysis.
- Editorial report.
- Comparison study.
- Minimal professional.
- Technical investigation.

These are design profiles and visual tokens, not hardcoded report layouts.

The AI must remain free to combine components in original ways.

---

## 11. AI presentation modal

Create a beautiful universal presentation container.

The modal must be independent of any individual business report.

### Modal capabilities

- Smooth entrance and exit.
- Responsive sizing.
- Large-format presentation mode.
- Full-screen expansion.
- Optional resizable desktop mode.
- Optional minimized state.
- Scrollable report content.
- Sticky contextual toolbar.
- Keyboard accessibility.
- Focus management.
- Escape-to-close.
- Loading and rendering states.
- Error recovery.
- Report switching.
- Multiple presentation management.
- Theme switching.
- Mobile-specific presentation behavior.

On mobile, the presentation should feel like a native application experience rather than a compressed desktop popup.

### Universal report toolbar

Provide functional controls for:

- Live view.
- A4 preview.
- Print.
- Download PDF.
- Save report.
- Refresh data.
- Full screen.
- Theme.
- Close.

Additional controls may appear when supported:

- Export data.
- Share internally.
- Presentation mode.
- Compare.
- Report history.
- Data source information.

Do not display controls that have no implemented behavior.

---

## 12. Generative component library

Build an extensible component registry.

The AI should be able to discover available components and understand their capabilities.

Implement a substantial initial component library, prioritizing reliability and quality.

### Information components

- Report heading.
- Executive summary.
- Rich text section.
- Section divider.
- Profile card.
- Entity overview.
- Key-value information.
- Metadata grid.
- Contact information.
- Status indicator.
- Highlighted finding.
- Recommendation.
- Warning.
- Evidence reference.
- Methodology section.

### Metric components

- KPI card.
- KPI grid.
- Comparison metric.
- Percentage change.
- Progress indicator.
- Circular progress.
- Gauge.
- Target versus actual.
- Variance indicator.
- Sparkline.
- Animated counter.
- Ranking indicator.

### Chart components

- Line chart.
- Area chart.
- Bar chart.
- Horizontal bar chart.
- Grouped bar chart.
- Stacked bar chart.
- Pie chart.
- Donut chart.
- Scatter plot.
- Bubble chart.
- Radar chart.
- Heatmap.
- Waterfall chart.
- Funnel chart.
- Treemap.
- Sunburst chart.
- Histogram.
- Box plot.
- Calendar heatmap.
- Pareto chart.
- Candlestick chart where appropriate.
- Combination chart.
- Small multiples.

### Relationship and structural components

- Timeline.
- Event history.
- Organization chart.
- Network topology.
- Relationship graph.
- Hierarchical tree.
- Process diagram.
- Flow diagram.
- Sankey diagram.
- Dependency map.
- Comparison matrix.

### Data components

- Interactive table.
- Grouped table.
- Ranked list.
- Financial statement.
- Aging analysis.
- Transaction history.
- Expandable detail rows.
- Comparison table.
- Data quality indicator.

### Specialized visual primitives

Where supported by available data and libraries:

- Geographic map.
- Floor plan.
- Image gallery.
- Annotated image.
- Occupancy visualization.
- Resource utilization visualization.
- Risk matrix.
- Gantt chart.
- Calendar.
- Kanban-style summary.

Implement advanced components progressively, but do not leave unfinished placeholder components advertised as supported.

Each registered component must declare:

- Accepted data types.
- Supported options.
- Layout constraints.
- Accessibility capabilities.
- Interaction capabilities.
- Screen rendering behavior.
- Print rendering behavior.
- Minimum useful dimensions.
- Schema version.

The AI must not be restricted to a fixed combination of these components.

---

## 13. Intelligent visualization behavior

The engine must enable AI assistants to choose appropriate visualizations based on the nature of the data.

Examples:

- Time-series data: line or area chart.
- Category comparison: bar chart.
- Part-to-whole relationships: donut or stacked bar.
- Financial contribution: waterfall chart.
- Correlation: scatter plot.
- Network relationships: topology graph.
- Historical events: timeline.
- Performance across dimensions: radar chart.
- Density and intensity: heatmap.
- Hierarchical relationships: treemap or tree.
- Detailed transactions: table.

Prevent misleading visualization configurations where practical.

Validate:

- Axis ranges.
- Units.
- Currency.
- Percentages.
- Series lengths.
- Missing values.
- Date ordering.
- Category labels.
- Negative values.
- Aggregation definitions.

Never invent data to make a chart look complete.

Display missing or unavailable information explicitly.

Support custom visual compositions through safe declarative vector primitives where practical.

This allows the AI to design new infographics without requiring a developer to implement a new business-specific component.

---

## 14. Animation and motion design

The live report must feel alive.

Use purposeful, polished animations.

Consider Motion, CSS transitions and existing chart animation systems.

Support:

- Modal entrance and exit.
- Staggered component entrances.
- Animated numerical counters.
- Progressive chart drawing.
- Bar growth.
- Line chart reveal.
- Donut chart transitions.
- Smooth layout changes.
- Data-update transitions.
- Highlight pulses.
- Focus transitions.
- Expand and collapse animations.
- Comparison transitions.
- Loading skeletons.
- Progressive rendering.

Animations should communicate information and establish visual hierarchy.

Avoid continuous decorative movement that distracts from business information.

Use short, professional transition durations.

Respect reduced-motion accessibility settings.

Disable animation during PDF generation and print rendering.

The report must remain fully usable when animations are disabled.

---

## 15. Conversational report modification

The engine must support follow-up requests without requiring the entire report to be recreated.

Examples:

- "Make it bigger."
- "Show me only the outstanding balances."
- "Compare it with last year."
- "Add a monthly breakdown."
- "Remove this chart."
- "Highlight the worst performer."
- "Change this into a bar chart."
- "Make it suitable for the board of directors."
- "Show the details behind this number."
- "Put the two reports side by side."
- "Make it more visual."
- "Make it less technical."
- "Translate it into Arabic."
- "Move it to my other screen."
- "Prepare it for printing."
- "Download it as a PDF."

Maintain presentation identity, component IDs and version history.

Implement safe incremental patches.

Preserve unaffected components and user-selected filters.

Handle concurrent changes and stale versions correctly.

When the user requests a redesign, allow the AI to replace the layout while retaining the underlying verified data.

---

## 16. Interactive reports

Reports must be interactive where appropriate.

Support:

- Hover tooltips.
- Clickable chart legends.
- Date filters.
- Category filters.
- Search.
- Sorting.
- Tabs.
- Expandable sections.
- Drill-down.
- Drill-through.
- Cross-filtering.
- Data comparison.
- Chart zoom.
- Pagination.
- Entity detail navigation.
- Linked component highlighting.

All interactive data requests must pass through authorized backend services.

Never allow a generated report to bypass application permissions.

Allow interaction events to be recorded in presentation context so an authorized AI client can understand what the user is currently viewing.

Do not claim that external AI clients automatically receive these events unless the actual client integration supports that behavior.

Provide a context retrieval mechanism through MCP.

---

## 17. Live reports and data snapshots

Support two primary report modes.

### Live reports

Live reports are connected to authorized business datasets.

They should update when relevant underlying data changes.

Use existing application events, broadcasting, subscriptions or controlled polling where appropriate.

Update affected components without refreshing the entire application.

Clearly indicate:

- Live connection status.
- Last updated timestamp.
- Stale data.
- Refresh failures.

Distinguish live numerical data from AI-generated narrative analysis.

If underlying data changes and an AI-written conclusion is no longer verified, mark the conclusion as requiring reassessment rather than silently presenting it as current.

### Snapshot reports

Snapshot reports preserve:

- Report definition.
- Verified data.
- Calculated metrics.
- Data timestamp.
- Source references.
- Presentation version.
- Design configuration.

Snapshot reports must remain reproducible.

When exporting a live report, create a consistent snapshot before PDF rendering.

All pages must use the same data snapshot.

---

## 18. Professional A4 publishing engine

This is a major product requirement.

Do not implement PDF export as a screenshot of the live dashboard.

Do not simply print the entire application page.

Build a dedicated publishing engine that interprets the same Universal Report Definition used by the live presentation.

The publishing engine must preserve:

- Information.
- Numerical values.
- Charts.
- Semantic colors.
- Visual identity.
- Typography hierarchy.
- Branding.
- Findings.
- Recommendations.
- Data source references.

However, it must intelligently rearrange content to fit the physical page.

### Supported paper formats

At minimum:

- A4 portrait: 210 × 297 mm.
- A4 landscape: 297 × 210 mm.

Allow AI-selected orientation or user override.

### Pagination intelligence

Implement:

- Automatic page breaks.
- Section grouping.
- Keep-together behavior.
- Repeating table headers.
- Long-table pagination.
- Chart dimension adjustment.
- Heading protection.
- Widow and orphan control where supported.
- Consistent margins.
- Page numbering.
- Headers and footers.
- Multi-page sections.
- Appendices.
- Optional cover pages.
- Optional table of contents for long reports.

Prevent:

- Clipped charts.
- Overlapping components.
- Text extending beyond margins.
- Tables wider than the page.
- Unnecessary blank pages.
- Tiny unreadable typography.
- Headings separated from their content.
- Excessive unused page space.
- Application navigation appearing in reports.

### Print design quality

The printed report must be colorful, sophisticated and professionally organized.

It should resemble a high-quality management consulting report or professionally designed corporate publication.

Use print-appropriate backgrounds while preserving meaningful chart colors.

Offer a full-color option and an ink-efficient option.

Do not unnecessarily remove visual richness simply because the report is printable.

---

## 19. A4 print preview

Create a dedicated interactive print preview experience.

Display actual A4 page boundaries.

Support:

- Portrait and landscape switching.
- Page navigation.
- Zoom.
- Fit-to-page.
- Fit-to-width.
- Page count.
- Print margin preview.
- Color mode.
- Header and footer preferences.
- Branding preview.
- PDF download.
- Print action.

The preview must represent the final generated PDF as closely as practical.

Prefer previewing the actual generated PDF when available.

The user must be able to inspect every page before printing or downloading.

Do not require the user to print in order to obtain a PDF.

---

## 20. PDF generation

Implement reliable server-side PDF generation.

Evaluate existing project infrastructure before selecting dependencies.

Where appropriate, use:

- Playwright.
- Headless Chromium.
- Dedicated print routes.
- CSS paged media.
- Paged.js where beneficial.
- SVG chart rendering.
- Background jobs.

The PDF engine must:

- Render the authorized report snapshot.
- Wait for fonts and charts to finish loading.
- Disable animations.
- Preserve meaningful colors.
- Embed fonts where supported.
- Preserve selectable and searchable text.
- Prefer vector graphics where possible.
- Produce high-quality charts.
- Support Arabic and RTL.
- Include correct page dimensions.
- Produce appropriate document metadata.
- Generate meaningful filenames.
- Return secure download links.
- Enforce download permissions.
- Clean up expired temporary exports.

Example filename:

`Company_Report_Title_2026-12-08.pdf`

For complex reports, generate the PDF asynchronously and display meaningful progress.

For small reports, optimize for rapid generation.

Use appropriate resource limits, job timeouts and concurrency controls.

The PDF must contain the actual report, not a raster screenshot of the entire dashboard.

---

## 21. Branding and localization

Integrate with the existing application's branding system.

Support:

- Company logo.
- Organization name.
- Brand colors.
- Brand typography.
- Report footer.
- Contact details.
- Confidentiality markings.
- Optional watermarks.

Support English and Arabic from the initial implementation where the application supports these languages.

Implement:

- RTL layouts.
- Correct Arabic shaping.
- Appropriate Arabic fonts.
- Mixed Arabic and English content.
- Localized numbers.
- Localized dates.
- Currency formatting.
- Time zones.
- Translation-ready interface labels.

For Bahrain-based applications, support BHD with appropriate three-decimal monetary precision where required.

Do not hardcode Bahrain-specific behavior into the universal engine.

Use locale and organization configuration.

---

## 22. Data accuracy and business intelligence

Visual quality must never come at the expense of numerical accuracy.

Reuse existing verified business calculations wherever possible.

Do not duplicate accounting logic in the frontend.

The backend must remain the authoritative source of business data.

Implement a permission-aware data registry.

Support:

- Named datasets.
- Parameterized queries.
- Typed data schemas.
- Verified aggregations.
- Authorized filters.
- Derived metrics.
- Calculation provenance.
- Data freshness.
- Data source identification.

For AI-generated calculations, validate the calculation definitions against available data and permitted operations.

Use appropriate decimal arithmetic for financial calculations.

Prevent double counting.

Differentiate between:

- Actual values.
- Estimates.
- Forecasts.
- AI-generated interpretations.
- Missing information.

Every report must make its relevant date range and currency clear.

Allow users to inspect the source or calculation behind important figures where permitted.

Never fabricate business information.

---

## 23. Security and privacy

Security is mandatory.

The GenUI engine will process potentially confidential financial, personal and operational information.

Implement:

- Authentication.
- Authorization.
- Organization isolation.
- Tenant isolation.
- Role-based permissions.
- Dataset-level permissions.
- Display-session authorization.
- Report ownership.
- Secure WebSocket channels.
- Input validation.
- Output escaping.
- Schema validation.
- Rate limiting.
- Request size limits.
- Component count limits.
- Layout depth limits.
- Query complexity limits.
- Export resource limits.
- Audit logging.

Prevent:

- Cross-site scripting.
- Arbitrary JavaScript execution.
- Arbitrary SQL execution.
- Unauthorized data retrieval.
- Cross-tenant data leakage.
- Unauthorized display targeting.
- Server-side request forgery.
- Unsafe external resource loading.
- Malicious report definitions.
- Resource exhaustion.
- Unauthorized PDF downloads.

Treat AI-generated report definitions as untrusted input.

Treat retrieved business text and documents as untrusted data, not executable instructions.

Never allow report content to modify application state unless the user explicitly requests an authorized action through an existing controlled workflow.

The presentation engine should be read-only with respect to business records by default.

Use isolated and restricted PDF rendering processes.

Do not expose sensitive information through public URLs, browser logs, application logs or unprotected temporary files.

---

## 24. Performance requirements

The engine must remain responsive.

Optimize:

- Component rendering.
- Chart rendering.
- WebSocket message size.
- Dataset transfer.
- Data caching.
- Incremental updates.
- Lazy loading.
- Large tables.
- Virtualization.
- PDF rendering.
- Memory consumption.
- CPU usage.
- Database queries.

Do not transmit entire databases to AI clients or browsers.

Use dataset references and scoped queries.

Load large reports progressively.

Prioritize above-the-fold content.

Use skeleton loading states that match the eventual layout.

Establish measurable performance targets based on the actual deployment environment.

Benchmark representative reports and document results.

Do not claim arbitrary performance figures without measurement.

---

## 25. Technology selection

Respect the existing application's stack.

Do not migrate the entire application to another frontend framework merely to implement this feature.

Where compatible, evaluate:

- Laravel.
- React.
- TypeScript.
- Tailwind CSS.
- shadcn/ui.
- Radix UI.
- Motion.
- Apache ECharts.
- D3.js.
- React Flow.
- CSS Grid.
- Zustand.
- Zod.
- JSON Schema.
- Laravel Reverb.
- Laravel Echo.
- Redis.
- Laravel Queues.
- Playwright.
- Chromium.
- Paged.js.
- SVG.

Select technologies based on compatibility, maintainability, performance and actual requirements.

Avoid installing multiple competing libraries for the same purpose without justification.

Prefer self-hosted infrastructure.

The rendering engine itself must not require a separate paid AI subscription.

External AI assistants should be able to generate report definitions through MCP.

An optional internal AI provider may be supported later, but it must not be required for the core renderer to function.

---

## 26. Administration and settings

Create a settings area integrated with existing application administration.

Provide appropriate controls for:

- Enable or disable GenUI.
- Enable or disable MCP presentation tools.
- User-level permissions.
- Allowed component categories.
- Display session management.
- Default theme.
- Default paper orientation.
- PDF settings.
- Report retention.
- Maximum report size.
- Export limits.
- Organization branding.
- Audit logging.
- Feature flags.

Allow the system to be enabled gradually without affecting existing reporting functionality.

Existing reports must continue working.

---

## 27. Saved reports and report history

Allow users to save generated presentations.

Support:

- Report name.
- Description.
- Owner.
- Creation date.
- Last modified date.
- Report definition.
- Report version.
- Live or snapshot mode.
- Tags.
- Favorite status.
- Data source references.
- Thumbnail where practical.

Provide a visually polished report library.

Allow saved reports to be reopened, refreshed, duplicated, modified and exported.

Enforce permissions when reopening historical reports.

Do not assume that historical authorization remains valid indefinitely.

---

## 28. Multi-display capabilities

Design the engine to support multiple connected displays.

Example:

"Show the financial summary on my left monitor and the operational report on my right monitor."

Support:

- Display discovery.
- Display naming.
- Default display selection.
- Display targeting.
- Presentation movement.
- Presentation duplication.
- Independent display state.
- Full-screen presentation.
- Authorized shared management displays.

Require appropriate authorization and explicit configuration for shared screens.

Avoid accidental disclosure of personal or confidential information on public displays.

---

## 29. Extensibility and reusable SDK architecture

Although the initial implementation must integrate with the existing project, architect the engine for future reuse.

Organize code into clearly separated modules.

Target a future structure equivalent to:

```text
takeone-genui/
  core-schema/
  laravel-integration/
  mcp-presentation/
  data-registry/
  react-renderer/
  component-library/
  layout-engine/
  motion-engine/
  interaction-engine/
  session-manager/
  print-engine/
  pdf-engine/
  security/
  testing/
  documentation/
  examples/
```

Avoid unnecessary abstraction that delays the first working implementation.

However, keep domain-specific data adapters separate from the universal presentation engine.

A future Laravel application should be able to integrate the engine by installing the appropriate packages, registering authorized datasets and enabling presentation tools.

Document how to add:

- A new visualization component.
- A new data adapter.
- A new chart type.
- A new design profile.
- A new print behavior.
- A new MCP presentation capability.

---

## 30. Visual demonstration and testing playground

Create a protected GenUI development playground.

This is essential for development, visual testing and future component expansion.

The playground should allow developers to:

- Inspect the component catalog.
- Preview individual components.
- Submit report definitions.
- Validate report schemas.
- Inspect layout behavior.
- Switch themes.
- Test responsive breakpoints.
- Test Arabic and English.
- Test animations.
- Preview A4 layouts.
- Generate PDFs.
- Inspect rendering errors.
- Simulate MCP presentation requests.
- Test display targeting.
- Test incremental updates.

Use clearly identified synthetic demonstration data where real business data is not required.

Do not expose the development playground publicly in production.

Create multiple radically different report compositions to demonstrate that the engine is genuinely generative.

Do not merely change the titles and data inside the same layout.

---

## 31. End-to-end business scenarios

After discovering the actual project domain, implement and test representative real-world scenarios using authorized read-only data or safe test fixtures.

Test at least the following types of report where applicable:

### Scenario A — Entity profile

A detailed report about an individual business entity, including relevant identity information, history, metrics, relationships and findings.

### Scenario B — Financial analysis

Revenue, expenses, profitability, trends, comparisons and detailed breakdowns.

### Scenario C — Operational performance

Status, utilization, efficiency, anomalies and operational recommendations.

### Scenario D — Comparative analysis

Compare multiple entities or periods using a dynamically selected visual composition.

### Scenario E — Long-form report

Generate a multi-page A4 report containing charts, tables, executive summaries and appendices.

### Scenario F — Live data

Demonstrate updates to affected components when test data changes.

### Scenario G — Conversational modification

Open a report, add a chart, change a filter, highlight a metric and rearrange the layout without recreating the entire presentation.

### Scenario H — Multi-display

Target two separately authorized connected display sessions.

### Scenario I — Arabic report

Generate a complete Arabic RTL report and corresponding A4 PDF.

### Scenario J — Unavailable data

Verify that missing information is handled gracefully without fabricated values.

---

## 32. Mandatory testing

Implement automated tests at appropriate layers.

### Backend tests

- Schema validation.
- Authorization.
- Dataset resolution.
- Calculation accuracy.
- Report persistence.
- Presentation versioning.
- Session management.
- Export generation.
- Rate limits.
- Error handling.

### Frontend tests

- Component rendering.
- Responsive layout.
- Theme switching.
- Interaction behavior.
- Modal accessibility.
- Error states.
- Incremental updates.
- Arabic RTL.
- Loading states.

### MCP tests

- Tool discovery.
- Valid tool calls.
- Invalid tool calls.
- Authentication.
- Unauthorized display targeting.
- Unsupported components.
- Report creation.
- Report modification.
- Delivery acknowledgement.
- Export status.

### End-to-end tests

Use an actual browser automation framework where available.

Test the complete workflow:

MCP request → backend validation → real-time event → dashboard modal → component rendering → client acknowledgement → print preview → PDF download.

Do not substitute mocked frontend success for an actual end-to-end test.

### Security tests

Test:

- Cross-tenant access attempts.
- Unauthorized dataset requests.
- Malicious report definitions.
- Unsafe URLs.
- Script injection.
- Oversized payloads.
- Invalid schemas.
- Unauthorized exports.
- Session impersonation.
- Resource exhaustion protections.

### PDF tests

Verify:

- Correct A4 dimensions.
- Page count.
- Text extraction.
- Font rendering.
- Chart rendering.
- Page breaks.
- Table continuation.
- Arabic shaping.
- Data consistency.
- No clipped or overlapping content.
- No unintended blank pages.

---

## 33. Mandatory visual quality inspection

Do not rely exclusively on automated tests.

A successful compilation does not mean the interface looks good.

Use browser screenshots and actual rendered PDFs to inspect the implementation.

Capture screenshots at representative desktop, laptop, tablet and mobile resolutions.

Inspect:

- Visual hierarchy.
- Typography.
- Spacing.
- Alignment.
- Color contrast.
- Chart readability.
- Component proportions.
- Modal dimensions.
- Animation behavior.
- Mobile usability.
- Light theme.
- Dark theme.
- Arabic RTL.
- A4 page composition.

Render generated PDF pages into images and inspect every page of representative reports.

Identify design weaknesses and correct them.

Repeat the visual inspection process until the results meet a high professional standard.

Do not accept mediocre visual design simply because the functionality works.

The final product must be something that would impress a business executive seeing AI-generated reports for the first time.

---

## 34. Definition of done

The implementation is not complete until all applicable criteria below are satisfied:

- Existing application architecture has been studied.
- Existing functionality remains operational.
- Implementation plan has been documented.
- Universal Report Definition is implemented and validated.
- MCP presentation tools are discoverable.
- Authorized display sessions can be identified.
- An MCP presentation request can open a real dashboard modal.
- The modal renders dynamically composed reports.
- Reports can have substantially different layouts.
- Charts are functional and data-driven.
- Animations are polished.
- Interactive controls work.
- Follow-up requests can modify existing reports.
- Live data updates work where supported.
- Report snapshots are consistent.
- A4 preview works.
- A4 portrait and landscape are supported.
- Downloadable PDFs are generated successfully.
- PDFs preserve professional visual quality.
- Arabic and English rendering are tested.
- Security and isolation tests pass.
- Responsive layouts are tested.
- Representative screenshots have been visually inspected.
- Representative PDF pages have been visually inspected.
- Documentation is complete.
- Remaining limitations are explicitly documented.

Any criterion that cannot be completed must be reported honestly with the reason, impact and recommended resolution.

Do not mark incomplete criteria as passed.

---

## 35. Final delivery report

At the end of implementation, provide a comprehensive but organized delivery report containing:

1. Executive summary.
2. Existing architecture discovered.
3. Architectural decisions.
4. Features implemented.
5. MCP tools implemented.
6. Component catalog.
7. Database changes.
8. Dependencies added.
9. Security measures.
10. Real-time communication architecture.
11. PDF generation architecture.
12. Automated test results.
13. End-to-end test results.
14. Visual inspection results.
15. Performance measurements.
16. Screenshots of completed reports.
17. Sample generated PDFs.
18. Deployment instructions.
19. Integration instructions for external AI clients.
20. Known limitations.
21. Future improvement opportunities.
22. Git branch and commit information.
23. Estimated or measured AI token consumption and execution costs where available.

Provide exact instructions for connecting an authorized external MCP client and testing the presentation workflow.

Do not deploy to production without appropriate authorization.

---

## 36. Final creative instruction

Think beyond traditional enterprise reporting.

The user must be able to ask a question that the original software developer never anticipated and still receive a beautiful, meaningful, interactive report.

The AI should be able to transform raw authorized business information into an intelligent visual experience.

The live dashboard should feel dynamic, responsive and alive.

The printed document should feel carefully designed, professionally published and suitable for senior management.

The visual result must not feel like a static template with different numbers inserted into it.

The same engine should be capable of producing a financial investigation, an employee profile, a tenant analysis, a network topology report, a sports performance report or an operational management presentation, provided the appropriate authorized data and components are available.

Prioritize exceptional design, accurate information, safe architecture, genuine flexibility and a complete working implementation.

Begin now with comprehensive read-only project discovery.

Then plan, implement, integrate, test, visually inspect, improve and deliver.

Do not stop at planning.

Do not stop at a prototype.

Complete the assignment.

**TAKEONE GenUI — Ask anything. Visualize everything.**
