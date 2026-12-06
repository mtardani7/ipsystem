<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddReviewReminderCadence extends Migration
{
    protected $connection = 'mysql3';

    public function up()
    {
        foreach (['document_review_reminder_tracking', 'document_review_reminder_owner_tracking'] as $tableName) {
            $schema = Schema::connection('mysql3');
            if (!$schema->hasTable($tableName)) continue;

            $schema->table($tableName, function (Blueprint $table) use ($schema, $tableName) {
                if (!$schema->hasColumn($tableName, 'REMINDER_COUNT')) {
                    $table->unsignedTinyInteger('REMINDER_COUNT')->default(0);
                }
                if (!$schema->hasColumn($tableName, 'LAST_SENT_AT')) {
                    $table->dateTime('LAST_SENT_AT')->nullable();
                }
            });

            // Existing cycle markers mean one reminder was already sent under
            // the old once-per-cycle behavior. Start those rows at one.
            DB::connection('mysql3')->table($tableName)
                ->whereNotNull('REMINDER_CYCLE')
                ->where('REMINDER_CYCLE', '<>', '')
                ->where('REMINDER_COUNT', 0)
                ->update([
                    'REMINDER_COUNT' => 1,
                    'LAST_SENT_AT' => DB::raw('COALESCE(LAST_SENT_AT, NOW())'),
                ]);
        }
    }

    public function down()
    {
        // Preserve reminder delivery history when rolling back.
    }
}
