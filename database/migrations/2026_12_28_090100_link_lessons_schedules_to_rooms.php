<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->unsignedBigInteger('room_id')->nullable()->after('lesson_id');
        });

        // Номера залов, которые уже встречаются в расписании, превращаем
        // в записи справочника: вместимость берём по самому большому набору,
        // который в этом зале уже планировали.
        $existing = DB::table('lessons_schedules')
            ->select('room_number')
            ->selectRaw('MAX(max_students) AS max_students')
            ->groupBy('room_number')
            ->get();

        foreach ($existing as $room)
        {
            $roomId = DB::table('rooms')->where('number', $room->room_number)->value('id');

            $roomId ??= DB::table('rooms')->insertGetId([
                'number' => $room->room_number,
                'name' => 'Зал №'.$room->room_number,
                'description' => null,
                'capacity' => max((int) $room->max_students, 10),
                'created_at' => now(),
            ]);

            DB::table('lessons_schedules')
                ->where('room_number', $room->room_number)
                ->update(['room_id' => $roomId]);
        }

        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->unsignedBigInteger('room_id')->nullable(false)->change();
            $table->index('room_id');
            $table->foreign('room_id')->references('id')->on('rooms');
            $table->dropColumn('room_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->integer('room_number')->nullable()->after('lesson_id');
        });

        DB::table('lessons_schedules AS s')
            ->join('rooms AS r', 'r.id', '=', 's.room_id')
            ->update(['s.room_number' => DB::raw('r.number')]);

        Schema::table('lessons_schedules', function (Blueprint $table) {
            $table->integer('room_number')->nullable(false)->change();
            $table->index('room_number');
            $table->dropForeign(['room_id']);
            $table->dropColumn('room_id');
        });
    }
};
