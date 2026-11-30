<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained('agents');
            $t->foreignId('customer_id')->nullable()->constrained('customers');
            $t->foreignId('order_id')->nullable()->unique()->constrained('orders');
            $t->string('status')->default('pending');
            $t->unsignedInteger('version')->default(1);
            $t->json('payload');
            $t->json('protected_fields');
            $t->json('sources');
            $t->timestamps();
            $t->index(['status', 'updated_at']);
            $t->index(['customer_id', 'status']);
        });
        Schema::create('order_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained('agents');
            $t->foreignId('order_id')->constrained('orders');
            $t->foreignId('origin_draft_id')->nullable()->constrained('order_drafts');
            $t->string('status')->default('pending');
            $t->unsignedInteger('version')->default(1);
            $t->string('base_version', 64);
            $t->json('base_context');
            $t->json('groups');
            $t->json('sources');
            $t->json('review')->nullable();
            $t->timestamps();
            $t->index(['status', 'updated_at']);
            $t->index(['order_id', 'created_at']);
        });
        Schema::create('order_intake_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('draft_id')->nullable()->constrained('order_drafts');
            $t->foreignId('submission_id')->nullable()->constrained('order_submissions');
            $t->string('actor_type');
            $t->unsignedBigInteger('actor_id');
            $t->string('event');
            $t->json('data');
            $t->timestamp('created_at');
            $t->index(['draft_id', 'id']);
            $t->index(['submission_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_intake_events');
        Schema::dropIfExists('order_submissions');
        Schema::dropIfExists('order_drafts');
    }
};
