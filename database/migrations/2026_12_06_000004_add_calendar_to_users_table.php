<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which calendar a person reads dates in. Dates are always stored in the Gregorian calendar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('calendar', 10)->default('gregorian');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_calendar_check CHECK (calendar IN ('gregorian', 'ethiopian'))");
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('calendar'));
    }
};
