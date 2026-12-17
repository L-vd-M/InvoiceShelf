<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->string('document_type', 20)->default('invoice');
            $table->string('name', 60);
            $table->json('layout');
            $table->unsignedInteger('version')->default(1);
            $table->string('compiled_hash', 64)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'document_type', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_templates');
    }
};
