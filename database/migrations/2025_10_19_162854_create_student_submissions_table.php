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
        Schema::create('student_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('assignment_document_id')->index();
            $table->uuid('user_id')->index();
            $table->string('file_url')->nullable(); // storage path
            $table->integer('submission_attempts')->default(1);
            $table->string('grade')->nullable();
            $table->text('remark')->nullable();
            $table->uuid('graded_by')->nullable()->index();
            $table->timestamp('graded_at')->nullable();
            $table->enum('status', ['submitted','re-submitted','graded','in-review','rejected'])->default('submitted');
            $table->timestamps();

            $table->foreign('assignment_document_id')
                ->references('id')->on('assignment_documents')
                ->onDelete('cascade');

            $table->foreign('user_id')
                ->references('id')->on('users')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_submissions');
    }
};
