<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dtdc_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('awb', 64);
            $table->char('event_key', 64)->unique();
            $table->string('scan_code', 32);
            $table->string('description');
            $table->string('location')->nullable();
            $table->dateTime('occurred_at');
            $table->index(['order_id', 'awb', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtdc_tracking_events');
    }
};
