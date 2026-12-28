<?php

use App\Enums\UserTypes;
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
        Schema::table('users', function (Blueprint $table) {
            $table->enum('user_type', UserTypes::cases());
            $table->string('firstname', length: 100)->nullable(false)->after('id')->comment('Имя');
            $table->string('lastname', length: 100)->nullable(false)->after('firstname')->comment('Фамилия');
            $table->string('patronymic', length: 100)->nullable(true)->after('lastname')->comment('Отчество');
            $table->string('phone', length: 16)->nullable(false);
            $table->string('organization_name', length: 255)->nullable(true);

            $table->unique('phone');
            foreach (['user_type', 'firstname', 'lastname', 'patronymic', 'organization_name'] as $iCol)
            {
                $table->index($iCol);
            }

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['organization_name', 'phone', 'patronymic', 'firstname', 'lastname', 'user_type'] as $column)
            {
                $table->dropColumn($column);
            }
        });

    }
};
