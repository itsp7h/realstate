<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\GenUI\CapabilitiesTool;
use App\Mcp\Tools\GenUI\ComponentSpecsTool;
use App\Mcp\Tools\GenUI\DatasetsTool;
use App\Mcp\Tools\GenUI\DisplayControlTool;
use App\Mcp\Tools\GenUI\DisplaysTool;
use App\Mcp\Tools\GenUI\ExportTool;
use App\Mcp\Tools\GenUI\LibraryTool;
use App\Mcp\Tools\GenUI\PresentTool;
use App\Mcp\Tools\GenUI\QueryDataTool;
use App\Mcp\Tools\GenUI\SchemaTool;
use App\Mcp\Tools\GenUI\SlideshowTool;
use App\Mcp\Tools\GenUI\StatusTool;
use App\Mcp\Tools\GenUI\UpdateTool;
use App\Mcp\Tools\GenUI\ValidateTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('TAKEONE GenUI')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
Build reports and presentations that open as polished, interactive views inside the user's real-estate application, using the company's own verified data.

Workflow:
1. genui_capabilities (once) → component types, vocabularies, datasets, connected displays, export formats.
2. genui_datasets {action:"describe"} for the datasets you need; genui_query_data to look at values before writing narrative.
3. Write a definition: components arranged in a layout, each bound to a dataset ("binding") — numbers must come from bindings, never typed into text. genui_component_specs gives exact props; genui_validate checks without saving.
4. genui_present to save and show it. Report the returned "delivery" state honestly: only "rendered" means the user can see it.
5. Follow-ups: genui_update with operations (by component id), genui_display_control to highlight/filter/focus, genui_displays to see what the user is looking at and clicking.

Money is Bahraini Dinar (BHD, 3 decimals). Respect the user's role: datasets you cannot see are not listed.
TXT)]
class GenUIServer extends Server
{
    protected array $tools = [
        CapabilitiesTool::class,
        ComponentSpecsTool::class,
        SchemaTool::class,
        DatasetsTool::class,
        QueryDataTool::class,
        ValidateTool::class,
        PresentTool::class,
        UpdateTool::class,
        DisplayControlTool::class,
        DisplaysTool::class,
        StatusTool::class,
        LibraryTool::class,
        ExportTool::class,
        SlideshowTool::class,
    ];

    protected array $resources = [];

    protected array $prompts = [];
}
