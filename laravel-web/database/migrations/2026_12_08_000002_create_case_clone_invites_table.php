<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_clone_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('sent_at');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('cloned_case_id')->nullable()->constrained('cases')->nullOnDelete();

            $table->unique(['case_id', 'requester_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_clone_invites');
    }
};
