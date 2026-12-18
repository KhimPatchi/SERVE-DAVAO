<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizer_verifications', function (Blueprint $table) {
            $table->boolean('permit_exempt')->default(false)->after('status');
        });

        DB::table('organizer_verifications')
            ->where('status', 'approved')
            ->update(['permit_exempt' => true]);
    }

    public function down(): void
    {
        Schema::table('organizer_verifications', function (Blueprint $table) {
            $table->dropColumn('permit_exempt');
        });
    }
};
