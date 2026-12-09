<?php

use App\Models\Appointment;
use App\Models\BillingInvoice;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->enum('status', [
                Appointment::STATUS_SCHEDULED,
                Appointment::STATUS_COMPLETED,
                Appointment::STATUS_CANCELLED,
            ])->default(Appointment::STATUS_SCHEDULED)->change();
        });

        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->enum('payment_status', [
                BillingInvoice::PAYMENT_UNPAID,
                BillingInvoice::PAYMENT_PAID,
                BillingInvoice::PAYMENT_REFUNDED,
            ])->default(BillingInvoice::PAYMENT_UNPAID)->change();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('status')->default(Appointment::STATUS_SCHEDULED)->change();
        });

        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->string('payment_status')->default(BillingInvoice::PAYMENT_UNPAID)->change();
        });
    }
};
