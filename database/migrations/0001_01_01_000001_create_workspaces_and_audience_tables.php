<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status')->default('active')->index();
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('viewer');
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
            $table->index(['user_id', 'role']);
        });

        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('canonical_email');
            $table->string('first_name')->default('');
            $table->string('last_name')->default('');
            $table->string('company')->default('');
            $table->json('tags')->nullable();
            $table->string('status')->default('unknown');
            $table->timestamps();
            $table->unique(['workspace_id', 'canonical_email']);
            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('consent_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id');
            $table->string('purpose');
            $table->string('status');
            $table->string('source');
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->foreign(['workspace_id', 'contact_id'])
                ->references(['workspace_id', 'id'])
                ->on('contacts')
                ->cascadeOnDelete();
            $table->index(['workspace_id', 'contact_id', 'occurred_at']);
        });

        Schema::create('suppression_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('canonical_email');
            $table->string('reason');
            $table->timestamp('effective_at');
            $table->timestamps();
            $table->unique(['workspace_id', 'canonical_email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppression_entries');
        Schema::dropIfExists('consent_events');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('workspaces');
    }
};
