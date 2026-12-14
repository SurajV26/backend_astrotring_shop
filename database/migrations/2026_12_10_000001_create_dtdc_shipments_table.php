<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dtdc_shipments', function (Blueprint $table) {
            $table->foreignId('order_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('is_cod');
            $table->string('status')->index();
            $table->string('awb', 64)->nullable()->unique();
            $table->timestamp('submitted_at')->nullable();
            $table->string('failure_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtdc_shipments');
    }
};
