<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('psychological_test_results', function (Blueprint $table): void {
            $table->foreignId('psychological_test_attempt_id')->nullable();
            $table->unique('psychological_test_attempt_id', 'psych_result_attempt_unique');
            $table->foreign('psychological_test_attempt_id', 'psych_result_attempt_fk')
                ->references('id')->on('psychological_test_attempts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('psychological_test_results', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['psychological_test_attempt_id']);
            } else {
                $table->dropForeign('psych_result_attempt_fk');
            }

            $table->dropUnique('psych_result_attempt_unique');
            $table->dropColumn('psychological_test_attempt_id');
        });
    }
};
