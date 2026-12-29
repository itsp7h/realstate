<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leases here roll over by themselves: a contract keeps going, term after
 * term, until someone ends it. These columns record the rollover and the end.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lease_contracts', function (Blueprint $table) {
            // The end date the contract was signed with, kept once the first
            // renewal moves lease_end_date on — and the basis for term length.
            $table->date('original_lease_end_date')->nullable()->after('lease_end_date');
            $table->unsignedInteger('renewal_count')->default(0)->after('original_lease_end_date');
            $table->date('terminated_on')->nullable()->after('renewal_count');
            $table->string('termination_reason', 500)->nullable()->after('terminated_on');
        });
    }

    public function down(): void
    {
        Schema::table('lease_contracts', function (Blueprint $table) {
            $table->dropColumn(['original_lease_end_date', 'renewal_count', 'terminated_on', 'termination_reason']);
        });
    }
};
