<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('assignment_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('assignment_document_id')->index();
            $table->uuid('class_id')->index();
            $table->uuid('published_by')->nullable()->index();
            $table->boolean('notification_sent')->default(false);
            $table->timestamps();

            // foreign constraints (optional, add cascade rules as you need)
            $table->foreign('assignment_document_id')
                ->references('id')->on('assignment_documents')
                ->onDelete('cascade');

            // `classes` table may be named 'class_groups' in your app; adjust if needed
            $table->foreign('class_id')
                ->references('id')->on('classes')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assignment_allocations');
    }
};
