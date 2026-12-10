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
        Schema::table('messages', function (Blueprint $table) {
            if (!Schema::hasColumn('messages', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('attachment_type');
            }
            if (!Schema::hasColumn('messages', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('messages', 'location_label')) {
                $table->string('location_label', 150)->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('messages', 'location_accuracy')) {
                $table->decimal('location_accuracy', 8, 2)->nullable()->after('location_label');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'latitude',
                'longitude',
                'location_label',
                'location_accuracy',
            ], fn (string $column) => Schema::hasColumn('messages', $column)));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
