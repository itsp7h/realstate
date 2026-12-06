<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free-text remarks on the two records that had none.
 *
 * Invoices, EWA bills and payments could already be annotated; the parties
 * and the agreement itself could not, so anything worth saying about a
 * tenant or a lease had to go on a document that happened to mention them.
 *
 * string(500) rather than text(), to match the `remarks` already on
 * invoices and ewa_bills — one meaning, one shape, one max length.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('remarks', 500)->nullable()->after('address');
        });

        Schema::table('lease_contracts', function (Blueprint $table) {
            // Beside `description`, which despite the name is the fit-out
            // classifier (Fitted / Shell & Core / Semi-Fitted), not prose.
            $table->string('remarks', 500)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });

        Schema::table('lease_contracts', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });
    }
};
