<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychological_test_attempts', function (Blueprint $table): void {
            $table->string('scoring_version', 40)->nullable();
        });

        Schema::table('psychological_test_results', function (Blueprint $table): void {
            $table->string('scoring_version', 40)->nullable();
            $table->boolean('passed_standard')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('psychological_test_results')->whereNull('passed_standard')->exists()) {
            throw new RuntimeException('Cannot restore a required pass status for results without a pass decision.');
        }

        Schema::table('psychological_test_results', function (Blueprint $table): void {
            $table->dropColumn('scoring_version');
            $table->boolean('passed_standard')->default(true)->change();
        });

        Schema::table('psychological_test_attempts', function (Blueprint $table): void {
            $table->dropColumn('scoring_version');
        });
    }
};
