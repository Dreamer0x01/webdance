<?php

use App\Enums\PaymentStatuses;
use App\Enums\PaymentTypes;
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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // Допускает NULL: возвращённая оплата отвязывается от записи, чтобы
            // запись можно было отменить, а денежный след остался — плательщик
            // и сумма хранятся здесь же.
            $table->unsignedBigInteger('registration_id')
                ->nullable()
                ->comment('Запись на проведение занятия; NULL — оплата отвязана');
            // Плательщик хранится отдельно намеренно: оплату можно будет
            // перепривязать к другой записи, и тогда registration_id изменится,
            // а чьи это деньги — должно остаться известно без раскопок в истории.
            $table->unsignedBigInteger('user_id')->comment('Плательщик');
            $table->enum('status', PaymentStatuses::cases());
            $table->enum('type', PaymentTypes::cases());
            $table->decimal('amount', 10, 2)->comment('Сумма в рублях');
            $table->timestamp('paid_at')->nullable()->comment('Когда деньги получены');
            $table->timestamp('refunded_at')->nullable()->comment('Когда деньги возвращены');
            $table->string('external_id', 191)->nullable()->comment('Идентификатор в платёжной системе');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index('registration_id');
            $table->index('user_id');
            $table->index('status');
            $table->index('external_id');
            // Запись не удалить, пока на ней висит оплата: денежный след важнее
            // удобства, поэтому внешний ключ без каскада.
            $table->foreign('registration_id')
                ->references('id')
                ->on('lesson_users_registrations');
            $table->foreign('user_id')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['registration_id']);
            $table->dropIfExists();
        });
    }
};
