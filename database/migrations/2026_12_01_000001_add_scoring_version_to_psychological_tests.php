<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychological_tests', function (Blueprint $table): void {
            $table->string('scoring_version', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('psychological_tests', function (Blueprint $table): void {
            $table->dropColumn('scoring_version');
        });
    }
};
