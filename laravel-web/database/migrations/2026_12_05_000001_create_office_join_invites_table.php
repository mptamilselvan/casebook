<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('office_join_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('offices')->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->string('title');
            $table->timestamp('sent_at');
            $table->timestamp('approved_at')->nullable();

            $table->unique(['office_id', 'requester_id', 'admin_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_join_invites');
    }
};
