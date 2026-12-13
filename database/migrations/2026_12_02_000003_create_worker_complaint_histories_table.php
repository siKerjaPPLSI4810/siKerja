<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_complaint_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('worker_complaint_id');
            $table->foreignId('actor_id')->nullable();
            $table->string('action_type', 30);
            $table->string('previous_status', 30);
            $table->string('new_status', 30);
            $table->text('handling_note')->nullable();
            $table->unsignedInteger('resulting_version');
            $table->dateTime('occurred_at', 0);

            $table->unique(['worker_complaint_id', 'resulting_version'], 'wch_complaint_version_unique');
            $table->index('actor_id', 'wch_actor_index');
            $table->foreign('worker_complaint_id', 'wch_complaint_fk')->references('id')->on('worker_complaints')->cascadeOnDelete();
            $table->foreign('actor_id', 'wch_actor_fk')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_complaint_histories');
    }
};
