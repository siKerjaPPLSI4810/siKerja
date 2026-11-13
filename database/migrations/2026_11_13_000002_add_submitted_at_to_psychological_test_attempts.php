<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychological_test_attempts', function (Blueprint $table): void {
            $table->timestamp('submitted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('psychological_test_attempts', function (Blueprint $table): void {
            $table->dropColumn('submitted_at');
        });
    }
};
