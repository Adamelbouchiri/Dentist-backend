<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $t) {
            $t->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $t->string('cancel_reason')->nullable();
            $t->string('payment_intent_id')->nullable()->index();
            // "{doctor_id}|{Y-m-d}|{H:i}" - null when cancelled. Guarantees no double booking.
            $t->string('slot_key')->nullable()->unique();
            $t->timestamp('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $t) {
            $t->dropForeign(['doctor_id']);
            $t->dropForeign(['service_id']);
            $t->dropIndex(['payment_intent_id']);
            $t->dropUnique(['slot_key']);
            $t->dropColumn(['doctor_id', 'service_id', 'cancel_reason', 'payment_intent_id', 'slot_key', 'reminded_at']);
        });
    }
};
