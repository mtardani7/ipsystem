<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDocumentReviewRequestLinks extends Migration
{
    protected $connection = 'mysql3';

    public function up()
    {
        $schema = Schema::connection('mysql3');
        if (!$schema->hasTable('document_review_request_links')) {
            $schema->create('document_review_request_links', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->string('DOCID', 50);
                $table->string('DOCREV', 50);
                $table->string('CYCLE_KEY', 64);
                $table->unsignedInteger('REQUEST_ID')->nullable();
                $table->unsignedInteger('CREATED_BY');
                $table->dateTime('created_at');
                $table->unique(['DOCID', 'DOCREV', 'CYCLE_KEY'], 'document_review_request_cycle_unique');
                $table->unique('REQUEST_ID', 'document_review_request_id_unique');
            });
        }
    }

    public function down()
    {
        // Preserve links between NOK reviews and requests if rolled back.
    }
}
