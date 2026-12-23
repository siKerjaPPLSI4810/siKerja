<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychological_tests', function (Blueprint $table): void {
            $table->json('scoring_config')->nullable();
        });

        Schema::table('psychological_test_attempts', function (Blueprint $table): void {
            $table->json('scoring_config')->nullable();
        });

        Schema::table('psychological_test_results', function (Blueprint $table): void {
            $table->json('scoring_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('psychological_test_results', function (Blueprint $table): void {
            $table->dropColumn('scoring_snapshot');
        });

        Schema::table('psychological_test_attempts', function (Blueprint $table): void {
            $table->dropColumn('scoring_config');
        });

        Schema::table('psychological_tests', function (Blueprint $table): void {
            $table->dropColumn('scoring_config');
        });
    }
};
