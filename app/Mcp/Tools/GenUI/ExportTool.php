<?php

namespace App\Mcp\Tools\GenUI;

use App\GenUI\Capabilities;
use App\GenUI\Publishing\ExportException;
use App\GenUI\Publishing\ExportService;
use App\GenUI\Schema\ObjectNode;
use App\GenUI\Schema\S;
use App\Models\GenUI\Export;
use App\Models\User;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('genui_export')]
#[Description(<<<'TXT'
Export a saved report: start {document_id, format: pdf|data_csv, version?, orientation?, color_mode?} → returns export_id; status {export_id} → progress and, when done, a download link the user can open while signed in; list {document_id}.
Exports freeze the data at the moment they run. Only formats marked available by genui_capabilities (section "formats") work on this server — never promise a format that is unavailable.
TXT)]
class ExportTool extends GenUITool
{
    protected function input(): ObjectNode
    {
        return S::obj([
            'action' => S::enum(['start', 'status', 'list']),
            'document_id' => S::str(26),
            'export_id' => S::str(26),
            'format' => S::enum(ExportService::FORMATS),
            'version' => S::int(1),
            'orientation' => S::enum(['portrait', 'landscape']),
            'color_mode' => S::enum(['full', 'ink_saver']),
        ], ['action']);
    }

    protected function run(array $args, User $user): array
    {
        $exports = app(ExportService::class);
        switch ($args['action']) {
            case 'start':
                if (empty($args['document_id']) || empty($args['format'])) {
                    throw new ToolException('invalid_arguments', 'start needs document_id and format.');
                }
                $doc = $this->document($args['document_id'], $user);
                try {
                    $export = $exports->start($doc, $user, $args['format'], array_intersect_key($args, array_flip(['orientation', 'color_mode'])), $args['version'] ?? null);
                } catch (ExportException $e) {
                    throw new ToolException($e->codeName, $e->getMessage(), ['available_formats' => array_keys(array_filter(app(Capabilities::class)->formats(), fn ($f) => $f['available']))]);
                }

                return ['document_id' => $doc->id, 'export' => $export->summary(),
                    'note' => $export->status === 'done' ? null : 'Running. Call genui_export {action:"status"} in a few seconds.'];

            case 'status':
                $export = Export::where('user_id', $user->id)->find($args['export_id'] ?? '');
                if ($export === null) {
                    throw new ToolException('not_found', 'No such export of yours.');
                }

                return ['document_id' => $export->document_id, 'export' => $export->summary()];

            default:
                $doc = $this->document((string) ($args['document_id'] ?? ''), $user);

                return ['document_id' => $doc->id, 'exports' => $doc->exports()->where('user_id', $user->id)->latest()->limit(20)->get()->map->summary()->all()];
        }
    }
}
