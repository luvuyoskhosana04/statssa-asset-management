<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_checkin_batches', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('actor_id')->index();
            $table->uuid('request_key');
            $table->string('payload_hash', 64);
            $table->integer('office_id');
            $table->json('result')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['actor_id', 'request_key']);
        });
        Schema::create('bulk_checkin_receipts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('batch_id')->index();
            $table->integer('user_id')->index();
            $table->json('details');
            $table->string('delivery_status', 24)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'user_id']);
        });
        Schema::create('project_accessory_holdings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('project_id')->unsigned()->index();
            $table->integer('accessory_id')->unsigned();
            $table->string('holder_type', 12);
            $table->integer('holder_id')->unsigned();
            $table->integer('qty')->unsigned();
            $table->integer('qty_returned')->unsigned()->default(0);
            $table->date('checked_out_on');
            $table->date('expected_return_on')->nullable();
            $table->text('note')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_accessory_holdings');
        Schema::dropIfExists('bulk_checkin_receipts');
        Schema::dropIfExists('bulk_checkin_batches');
    }
};
