<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_volunteers', function (Blueprint $table) {
            $table->string('withdrawal_cause', 50)->nullable()->after('cancellation_reason');
            $table->timestamp('withdrawn_at')->nullable()->after('withdrawal_cause');
            $table->foreignId('withdrawn_by_update_id')
                ->nullable()
                ->after('withdrawn_at')
                ->constrained('event_updates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_volunteers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('withdrawn_by_update_id');
            $table->dropColumn(['withdrawal_cause', 'withdrawn_at']);
        });
    }
};
