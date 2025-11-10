<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('assignment_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('file_url')->nullable();
            $table->enum('status', ['published','archived','draft'])->default('draft');
            $table->timestamp('due_date')->nullable();
            $table->integer('max_submissions')->nullable();
            $table->uuid('uploaded_by')->nullable()->index();
            $table->timestamp('uploaded_at')->nullable();
            $table->uuid('published_by')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            // optional indexes
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assignment_documents');
    }
};
