<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychological_tests', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->unsignedSmallInteger('cooldown_days')->nullable();
            $table->string('recognized_score_policy', 20)->default('latest');
            $table->unsignedSmallInteger('min_questions_per_package')->nullable();
            $table->unsignedSmallInteger('max_questions_per_package')->nullable();
            $table->unsignedSmallInteger('min_questions_per_category')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('psychological_tests', function (Blueprint $table): void {
            $table->dropColumn([
                'max_attempts',
                'cooldown_days',
                'recognized_score_policy',
                'min_questions_per_package',
                'max_questions_per_package',
                'min_questions_per_category',
            ]);
        });
    }
};
