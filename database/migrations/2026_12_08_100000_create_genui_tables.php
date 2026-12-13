<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAKEONE GenUI persistence. Purely additive: no existing table is touched,
 * so rolling back drops only GenUI's own tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Reports and decks share one lifecycle: versions, snapshots, exports.
        Schema::create('genui_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 10);                       // report | deck
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('description', 1000)->nullable();
            $table->string('status', 12)->default('draft');   // draft | saved | archived
            $table->string('mode', 10)->default('live');      // live | snapshot
            $table->unsignedInteger('current_version')->default(1);
            $table->json('tags')->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->string('origin', 12)->default('mcp');     // mcp | web | playground
            $table->string('client_name', 80)->nullable();    // MCP client that created it
            $table->string('thumbnail_path', 255)->nullable();
            $table->timestamp('last_presented_at')->nullable();
            // Reports are never erased from the app: "delete" archives them, restorable.
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'status']);
        });

        Schema::create('genui_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('document_id')->constrained('genui_documents')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('definition');                  // validated, normalised JSON
            $table->string('definition_hash', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('origin', 12)->default('mcp');
            $table->string('change_summary', 300)->nullable();
            $table->json('patch')->nullable();                // the ops that produced it, if patched
            $table->timestamps();
            $table->unique(['document_id', 'version']);
        });

        // Frozen data for reproducible publications (§17).
        Schema::create('genui_snapshots', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('genui_documents')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('data');                         // binding id => DataFrame array
            $table->string('data_hash', 64);
            $table->timestamp('data_as_of');
            $table->json('branding')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 20)->default('export');
            $table->timestamps();
            $table->index(['document_id', 'version']);
        });

        // One row per open, authenticated application tab (§9).
        Schema::create('genui_displays', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('secret_hash', 64);                // per-tab secret; ids alone are not credentials
            $table->string('name', 60);
            $table->string('device', 12)->default('desktop'); // desktop | tablet | mobile | tv
            $table->string('client', 120)->nullable();         // browser summary
            $table->unsignedSmallInteger('viewport_w')->nullable();
            $table->unsignedSmallInteger('viewport_h')->nullable();
            $table->json('capabilities')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_shared')->default(false);      // admin-designated management display
            $table->unsignedInteger('last_seq')->default(0);
            $table->json('context')->nullable();               // what the user is looking at now
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'last_seen_at']);
        });

        Schema::create('genui_display_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('display_id')->constrained('genui_displays')->cascadeOnDelete();
            $table->unsignedInteger('seq');
            $table->string('type', 40);
            $table->foreignUlid('document_id')->nullable()->constrained('genui_documents')->cascadeOnDelete();
            $table->unsignedInteger('version')->nullable();
            $table->json('payload')->nullable();
            // accepted → delivered → acknowledged → rendered | failed | expired
            $table->string('status', 14)->default('accepted');
            $table->string('idempotency_key', 64)->nullable();
            $table->json('diagnostics')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['display_id', 'seq']);
            $table->unique(['display_id', 'idempotency_key']);
            $table->index(['display_id', 'status']);
        });

        Schema::create('genui_exports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('genui_documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('snapshot_id')->nullable()->constrained('genui_snapshots')->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('format', 24);
            $table->string('language', 8)->nullable();
            $table->json('options')->nullable();
            $table->string('status', 10)->default('queued');   // queued | running | done | failed | expired
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('stage', 80)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('filename', 160)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->text('error')->nullable();
            $table->json('metrics')->nullable();               // durations, sizes, page counts
            $table->boolean('is_stale')->default(false);       // source changed after export
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['document_id', 'format', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        // Personal tokens for MCP clients: one user identity per AI connection.
        Schema::create('genui_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('token_hash', 64)->unique();
            $table->string('prefix', 16);
            $table->json('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('genui_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Observability and audit for presentation activity (§6 M).
        Schema::create('genui_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_id', 26)->nullable()->index();
            $table->string('display_id', 26)->nullable();
            $table->string('channel', 10);                    // mcp | web | system
            $table->string('action', 40);
            $table->string('outcome', 12)->default('ok');     // ok | denied | error
            $table->json('details')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('genui_activity');
        Schema::dropIfExists('genui_settings');
        Schema::dropIfExists('genui_access_tokens');
        Schema::dropIfExists('genui_exports');
        Schema::dropIfExists('genui_display_events');
        Schema::dropIfExists('genui_displays');
        Schema::dropIfExists('genui_snapshots');
        Schema::dropIfExists('genui_document_versions');
        Schema::dropIfExists('genui_documents');
    }
};
