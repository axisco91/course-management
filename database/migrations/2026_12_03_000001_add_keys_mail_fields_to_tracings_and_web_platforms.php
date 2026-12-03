<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracings', function (Blueprint $table) {
            if (!Schema::hasColumn('tracings', 'keys_message')) {
                $table->boolean('keys_message')->default(false)->after('one_week_message');
            }
            if (!Schema::hasColumn('tracings', 'keys_date_sent')) {
                $table->date('keys_date_sent')->nullable()->after('one_week_date_sent');
            }
        });

        Schema::table('web_platforms', function (Blueprint $table) {
            if (!Schema::hasColumn('web_platforms', 'keys_sender_username')) {
                $table->string('keys_sender_username')->nullable()->after('token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tracings', function (Blueprint $table) {
            if (Schema::hasColumn('tracings', 'keys_message')) {
                $table->dropColumn('keys_message');
            }
            if (Schema::hasColumn('tracings', 'keys_date_sent')) {
                $table->dropColumn('keys_date_sent');
            }
        });

        Schema::table('web_platforms', function (Blueprint $table) {
            if (Schema::hasColumn('web_platforms', 'keys_sender_username')) {
                $table->dropColumn('keys_sender_username');
            }
        });
    }
};
