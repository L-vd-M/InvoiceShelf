<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 120)->unique();
            $table->unsignedBigInteger('company_id');
            $table->string('type', 80);
            $table->string('tenant', 60);
            $table->string('subject_id', 191)->nullable();
            $table->string('state', 20);
            $table->string('reason', 60)->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->longText('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'company_id']);
            $table->index('subject_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_events');
    }
};
