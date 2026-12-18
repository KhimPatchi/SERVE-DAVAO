<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizer_permits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('organization_name', 255);
            $table->string('permit_number', 100);
            $table->string('issuing_authority', 255);
            $table->date('permit_issue_date');
            $table->date('permit_expiration_date');
            $table->string('document_path');
            $table->string('document_mime', 100);
            $table->string('status', 30)->default('pending');
            $table->text('status_reason')->nullable();
            $table->json('ocr_data')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizer_permits');
    }
};
