<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddMultiOwnerDocumentReviews extends Migration
{
    protected $connection = 'mysql3';

    public function up()
    {
        $schema = Schema::connection('mysql3');

        if (!$schema->hasTable('document_owner_assignments')) {
            $schema->create('document_owner_assignments', function (Blueprint $table) {
                $table->string('DOCID', 50);
                $table->string('DOCREV', 50);
                $table->unsignedInteger('OWNER_ID');
                $table->timestamps();
                $table->unique(['DOCID', 'DOCREV', 'OWNER_ID'], 'document_owner_assignments_unique');
                $table->index('OWNER_ID', 'document_owner_assignments_owner_index');
            });
        }

        if (!$schema->hasTable('document_owner_reviews')) {
            $schema->create('document_owner_reviews', function (Blueprint $table) {
                $table->increments('id');
                $table->string('DOCID', 50);
                $table->string('DOCREV', 50);
                $table->unsignedInteger('OWNER_ID');
                $table->string('CYCLE_KEY', 64);
                $table->string('REVIEWED', 20);
                $table->dateTime('REVIEWED_AT');
                $table->text('REVIEW_NOTE')->nullable();
                $table->unique(['DOCID', 'DOCREV', 'OWNER_ID', 'CYCLE_KEY'], 'document_owner_reviews_cycle_unique');
                $table->index('OWNER_ID', 'document_owner_reviews_owner_index');
            });
        }

        if (!$schema->hasTable('document_review_reminder_owner_tracking')) {
            $schema->create('document_review_reminder_owner_tracking', function (Blueprint $table) {
                $table->string('DOCID', 50);
                $table->string('DOCREV', 50);
                $table->unsignedInteger('OWNER_ID');
                $table->string('REMINDER_CYCLE', 64)->nullable();
                $table->primary(['DOCID', 'DOCREV', 'OWNER_ID'], 'document_review_reminder_owner_tracking_pk');
            });
        }

        // Copy existing single-owner assignments into the new relation without
        // deleting or modifying the legacy OWNER_ID values.
        DB::connection('mysql3')->table('masterlist')
            ->whereNotNull('OWNER_ID')
            ->orderBy('DOCID')->orderBy('DOCREV')
            ->chunk(200, function ($documents) {
                foreach ($documents as $document) {
                    $exists = DB::connection('mysql3')->table('document_owner_assignments')
                        ->where('DOCID', $document->DOCID)
                        ->where('DOCREV', $document->DOCREV)
                        ->where('OWNER_ID', $document->OWNER_ID)
                        ->exists();
                    if (!$exists) {
                        DB::connection('mysql3')->table('document_owner_assignments')->insert([
                            'DOCID' => $document->DOCID,
                            'DOCREV' => $document->DOCREV,
                            'OWNER_ID' => $document->OWNER_ID,
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                }
            });
    }

    public function down()
    {
        // Preserve assignment, review, and reminder history if rolled back.
    }
}
