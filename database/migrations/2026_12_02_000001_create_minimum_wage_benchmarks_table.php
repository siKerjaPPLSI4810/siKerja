<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('minimum_wage_benchmarks', function (Blueprint $table) {
            $table->id();
            $table->string('wage_type', 8);
            $table->string('region_key', 100);
            $table->string('region_code_edition', 80);
            $table->string('province_code', 32);
            $table->string('province_name', 150);
            $table->string('city_code', 32)->nullable();
            $table->string('city_name', 150)->nullable();
            $table->string('administrative_region_type', 12);
            $table->unsignedSmallInteger('year');
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3);
            $table->string('amount_basis', 40);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('source_document_number', 150);
            $table->string('source_document_title');
            $table->string('source_issuer');
            $table->text('source_url');
            $table->string('source_locator');
            $table->date('document_enacted_at');
            $table->string('verification_status', 16)->default('unverified');
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_by', 150)->nullable();
            $table->unsignedInteger('version');
            $table->foreignId('supersedes_id')->nullable()
                ->constrained('minimum_wage_benchmarks', indexName: 'mwb_supersedes_fk')
                ->noActionOnDelete();
            $table->timestamps();

            $table->unique(['wage_type', 'region_key', 'effective_from', 'version'], 'mwb_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minimum_wage_benchmarks');
    }
};
