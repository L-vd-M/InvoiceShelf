<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only register of every redeem code (and so every QR code) ever issued. The unique `code` column
 * spans all companies, and rows are never deleted, so a code can never be handed out twice even after
 * its voucher is removed. The voucher link is nullable for that reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_voucher_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedBigInteger('gift_voucher_id')->nullable()->index();
            $table->timestamp('issued_at')->useCurrent();
            $table->unsignedInteger('scan_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
        });

        foreach (DB::table('gift_vouchers')->select('id', 'company_id', 'redeem_code', 'created_at')->orderBy('id')->cursor() as $v) {
            DB::table('gift_voucher_codes')->insert([
                'code' => $v->redeem_code,
                'company_id' => $v->company_id,
                'gift_voucher_id' => $v->id,
                'issued_at' => $v->created_at ?? now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_voucher_codes');
    }
};
