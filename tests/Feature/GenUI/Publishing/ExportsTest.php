<?php

namespace Tests\Feature\GenUI\Publishing;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\CsvExporter;
use App\GenUI\Publishing\ExportService;
use App\GenUI\Publishing\PdfRenderer;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Export;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;

class ExportsTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['genui.jobs.driver' => 'sync', 'genui.node.chromium' => null]);
        $this->useFixtureDatasets();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function doc(?User $owner = null)
    {
        [$doc] = app(DocumentService::class)->create($owner ?? $this->user, $this->sampleReport(), 'mcp');

        return $doc;
    }

    public function test_csv_export_runs_and_downloads_exact_values(): void
    {
        $doc = $this->doc();
        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv'])->assertStatus(202);
        $this->assertSame('done', $res->json('export.status'));
        $this->assertStringEndsWith('-data.zip', $res->json('export.filename')); // two bindings → zip

        $export = Export::findOrFail($res->json('export.export_id'));
        $this->assertNotNull($export->snapshot_id);
        $this->assertSame(64, strlen($export->checksum));

        $download = $this->get("/genui/exports/{$export->id}/download")->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));

        $zip = new \ZipArchive;
        $zip->open($download->getFile()->getPathname());
        $csv = $zip->getFromName('monthly.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('1000.100', $csv); // exact stored string, not 1000.1
        $this->assertStringContainsString('0.000', $csv);
    }

    public function test_csv_neutralises_formula_cells_but_keeps_negative_numbers(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", CsvExporter::safe('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", CsvExporter::safe('@SUM(A1)'));
        $this->assertSame('-120.500', CsvExporter::safe('-120.500'));
        $this->assertSame('Al Waha', CsvExporter::safe('Al Waha'));
    }

    public function test_a_download_of_an_as_shown_copy_uses_its_kept_figures(): void
    {
        $doc = $this->doc();
        $this->getJson("/genui/documents/{$doc->id}/render")->assertOk();
        $shown = \App\Models\GenUI\Snapshot::where('document_id', $doc->id)->where('reason', 'shown')->firstOrFail();
        // Mark the kept copy so it is clear which figures went into the file.
        $data = $shown->data;
        $data['monthly']['rows'][0]['income'] = '777.777';
        $shown->update(['data' => $data]);

        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv', 'snapshot' => $shown->id])->assertStatus(202);
        $export = Export::findOrFail($res->json('export.export_id'));
        $this->assertSame($shown->id, $export->snapshot_id, 'no new snapshot of today');
        $zip = new \ZipArchive;
        $zip->open($this->get("/genui/exports/{$export->id}/download")->assertOk()->getFile()->getPathname());
        $this->assertStringContainsString('777.777', $zip->getFromName('monthly.csv'));

        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv', 'snapshot' => 'nope'])
            ->assertStatus(422)->assertJsonValidationErrors(['snapshot']);
        $other = $this->doc();
        $this->postJson("/genui/documents/{$other->id}/exports", ['format' => 'data_csv', 'snapshot' => $shown->id])->assertNotFound();
    }

    public function test_pdf_is_refused_truthfully_when_the_engine_is_missing(): void
    {
        $doc = $this->doc();
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'pdf'])
            ->assertStatus(422)->assertJsonPath('code', 'unavailable')->assertJsonValidationErrors(['format']);
        $this->assertSame(0, Export::count());

        $render = $this->getJson("/genui/documents/{$doc->id}/render")->assertOk();
        $this->assertSame(['data_csv', 'package_zip'], $render->json('export_formats'), 'only what works without the PDF engine');
    }

    public function test_validation_is_field_level(): void
    {
        $doc = $this->doc();
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'docx', 'orientation' => 'sideways'])
            ->assertStatus(422)->assertJsonValidationErrors(['format', 'orientation']);
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv', 'version' => 9])
            ->assertStatus(422)->assertJsonValidationErrors(['version']);
    }

    public function test_exports_are_owner_only(): void
    {
        $doc = $this->doc();
        $id = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv'])->json('export.export_id');

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson("/genui/exports/{$id}")->assertNotFound();
        $this->get("/genui/exports/{$id}/download")->assertNotFound();
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'data_csv'])->assertNotFound();
    }

    public function test_failed_render_marks_export_failed_with_reason(): void
    {
        $this->mock(PdfRenderer::class, fn ($m) => $m->shouldReceive('render')->andThrow(new \RuntimeException('Chromium crashed')));
        $doc = $this->doc();
        $export = Export::create(['document_id' => $doc->id, 'user_id' => $this->user->id, 'version' => 1, 'format' => 'pdf', 'status' => 'queued']);

        app(ExportService::class)->run($export->id);

        $export->refresh();
        $this->assertSame('failed', $export->status);
        $this->assertSame('Chromium crashed', $export->error);
    }

    public function test_print_totals_are_exact_decimals(): void
    {
        $data = PdfRenderer::withColumnTotals(['b' => [
            'columns' => [['key' => 'amt', 'type' => 'money', 'precision' => 3], ['key' => 'n', 'type' => 'integer'], ['key' => 'name', 'type' => 'string']],
            'rows' => [['amt' => '0.100', 'n' => 1, 'name' => 'a'], ['amt' => '0.200', 'n' => 2, 'name' => 'b'], ['amt' => null, 'n' => null, 'name' => 'c']],
        ]]);
        $this->assertSame('0.300', $data['b']['meta']['column_totals']['amt']); // not 0.30000000000000004
        $this->assertSame(3, $data['b']['meta']['column_totals']['n']);
        $this->assertArrayNotHasKey('name', $data['b']['meta']['column_totals']);
    }

    public function test_mcp_export_tool_starts_and_reports_status(): void
    {
        [, $plain] = AccessToken::issue($this->user, 'Claude');
        $doc = $this->doc();
        $call = fn (array $args) => $this->withHeaders(['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$plain}"])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'genui_export', 'arguments' => $args]])
            ->assertOk()->json('result');

        $started = $call(['action' => 'start', 'document_id' => $doc->id, 'format' => 'data_csv']);
        $this->assertFalse($started['isError'] ?? false, json_encode($started));
        $exportId = $started['structuredContent']['export']['export_id'];

        $status = $call(['action' => 'status', 'export_id' => $exportId]);
        $this->assertSame('done', $status['structuredContent']['export']['status']);
        $this->assertStringContainsString("/genui/exports/{$exportId}/download", $status['structuredContent']['export']['download_url']);

        $pdf = $call(['action' => 'start', 'document_id' => $doc->id, 'format' => 'pdf']);
        $this->assertTrue($pdf['isError']);
        $this->assertStringContainsString('unavailable', json_encode($pdf));
    }
}
