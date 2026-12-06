<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateDocumentReviewReminderSettings extends Migration
{
    protected $connection = 'mysql3';

    public function up()
    {
        $schema = Schema::connection('mysql3');
        if (!$schema->hasTable('document_review_reminder_settings')) {
            $schema->create('document_review_reminder_settings', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedTinyInteger('REVIEW_YEARS')->default(1);
                $table->unsignedTinyInteger('REMINDER_COUNT')->default(3);
                $table->unsignedSmallInteger('REMINDER_WINDOW_DAYS')->default(14);
                $table->dateTime('updated_at')->nullable();
            });
        }

        $settings = DB::connection('mysql3')->table('document_review_reminder_settings');
        if (!$settings->where('id', 1)->exists()) {
            $settings->insert([
                'id' => 1,
                'REVIEW_YEARS' => 1,
                'REMINDER_COUNT' => 3,
                'REMINDER_WINDOW_DAYS' => 14,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        foreach (['document_review_reminder_tracking', 'document_review_reminder_owner_tracking'] as $trackingTable) {
            if (!$schema->hasTable($trackingTable)) continue;
            if (!$schema->hasColumn($trackingTable, 'FIRST_SENT_AT')) {
                $schema->table($trackingTable, function (Blueprint $table) {
                    $table->dateTime('FIRST_SENT_AT')->nullable();
                });
            }
            DB::connection('mysql3')->table($trackingTable)
                ->where('REMINDER_COUNT', '>', 0)->whereNull('FIRST_SENT_AT')
                ->update(['FIRST_SENT_AT' => DB::raw('COALESCE(LAST_SENT_AT, NOW())')]);
            do {
                $rows = DB::connection('mysql3')->table($trackingTable)
                    ->whereNotNull('REMINDER_CYCLE')->where('REMINDER_CYCLE', '<>', '')
                    ->where('REMINDER_CYCLE', 'not like', '%|years:%')
                    ->orderBy('DOCID')->orderBy('DOCREV')->limit(200)->get();
                $changed = 0;
                foreach ($rows as $row) {
                    $update = DB::connection('mysql3')->table($trackingTable)
                        ->where('DOCID', $row->DOCID)->where('DOCREV', $row->DOCREV)
                        ->where('REMINDER_CYCLE', $row->REMINDER_CYCLE);
                    if (isset($row->OWNER_ID)) $update->where('OWNER_ID', $row->OWNER_ID);
                    $changed += $update->update(['REMINDER_CYCLE' => $row->REMINDER_CYCLE.'|years:1']);
                }
            } while (count($rows) && $changed);
        }
    }

    public function down()
    {
        // Preserve reminder preferences if this migration is rolled back.
    }
}
