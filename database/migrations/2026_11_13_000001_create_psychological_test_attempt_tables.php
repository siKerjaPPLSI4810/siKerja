<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('psychological_test_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jobseeker_profile_id')->constrained(indexName: 'psych_attempt_profile_fk')->cascadeOnDelete();
            $table->foreignId('psychological_test_id')->constrained(indexName: 'psych_attempt_test_fk')->restrictOnDelete();
            $table->string('test_title');
            $table->integer('duration_minutes');
            $table->timestamp('started_at');
            $table->timestamps();
        });

        Schema::create('psychological_attempt_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('psychological_test_attempt_id')->constrained(indexName: 'psych_question_attempt_fk')->cascadeOnDelete();
            // The original question may be deleted after its configuration has been copied.
            $table->unsignedBigInteger('source_question_id');
            $table->text('question_text');
            $table->string('category', 50);
            $table->integer('question_order');
            $table->json('options');
            $table->json('scores');
            $table->timestamps();
            $table->unique(['psychological_test_attempt_id', 'source_question_id'], 'psych_attempt_source_question_unique');
        });

        Schema::create('psychological_attempt_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('psychological_attempt_question_id')
                ->unique('psych_answer_question_unique')
                ->constrained(indexName: 'psych_answer_question_fk')
                ->cascadeOnDelete();
            $table->enum('selected_option', ['a', 'b', 'c', 'd']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('psychological_attempt_answers');
        Schema::dropIfExists('psychological_attempt_questions');
        Schema::dropIfExists('psychological_test_attempts');
    }
};
