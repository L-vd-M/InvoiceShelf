<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->unsignedBigInteger('item_id')->nullable()->index();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->unsignedBigInteger('sequence_number');
            $table->string('voucher_number', 40);
            $table->string('redeem_code', 20)->unique();
            $table->string('item_name')->nullable();
            $table->decimal('quantity', 15, 2)->default(1);
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email')->nullable();
            $table->string('sender_name')->nullable();
            $table->string('heading', 120)->nullable();
            $table->text('message')->nullable();
            $table->string('theme_color', 9)->default('#4f46e5');
            $table->date('expires_at')->nullable();
            $table->string('status', 10)->default('ACTIVE');
            $table->timestamp('sent_at')->nullable();
            $table->string('sent_to')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->string('claimed_note')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'sequence_number'], 'gift_vouchers_company_sequence_unique');
            $table->unique(['company_id', 'voucher_number'], 'gift_vouchers_company_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_vouchers');
    }
};
