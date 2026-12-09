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
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('recurring_appointment_series_id')
                ->nullable()
                ->after('service_id')
                ->constrained('recurring_appointment_series')
                ->nullOnDelete();
            $table->timestamp('reminder_sent_at')->nullable()->after('appointment_datetime');
            $table->index(['status', 'reminder_sent_at', 'appointment_datetime'], 'appointments_reminder_lookup_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_reminder_lookup_index');
            $table->dropConstrainedForeignId('recurring_appointment_series_id');
            $table->dropColumn('reminder_sent_at');
        });
    }
};
