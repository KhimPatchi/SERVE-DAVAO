<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizer_permits', function (Blueprint $table) {
            $table->foreignId('event_id')
                ->nullable()
                ->after('user_id')
                ->constrained('events')
                ->nullOnDelete();

            $table->index('event_id', 'organizer_permits_event_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('organizer_permits', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropIndex('organizer_permits_event_id_idx');
            $table->dropColumn('event_id');
        });
    }
};
