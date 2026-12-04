<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_inbox_dismissals', function (Blueprint $table) {
            $table->uuid('rental_id');
            $table->uuid('message_id');
            $table->primary(['rental_id', 'message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_inbox_dismissals');
    }
};
