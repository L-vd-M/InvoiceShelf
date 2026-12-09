<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->string('provider', 32)->nullable();
            $table->string('provider_message_id')->nullable()->index();
            $table->string('delivery_status', 32)->nullable();
            $table->text('delivery_detail')->nullable();
            $table->timestamp('delivery_updated_at')->nullable();
        });

        Schema::create('email_delivery_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('email_log_id')->nullable()->index();
            $table->string('event_id')->unique();
            $table->string('type', 64);
            $table->json('payload');
            $table->timestamp('received_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_delivery_events');

        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropColumn(['provider', 'provider_message_id', 'delivery_status', 'delivery_detail', 'delivery_updated_at']);
        });
    }
};
