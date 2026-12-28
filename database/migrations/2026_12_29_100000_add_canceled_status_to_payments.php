<?php

use App\Enums\PaymentStatuses;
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
        // Касса умеет отменять платежи, и такой платёж не должен держать запись
        // от отмены — для этого в перечислении появился статус canceled.
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('status', PaymentStatuses::cases())->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('status', ['pending', 'paid', 'refunded'])->change();
        });
    }
};
