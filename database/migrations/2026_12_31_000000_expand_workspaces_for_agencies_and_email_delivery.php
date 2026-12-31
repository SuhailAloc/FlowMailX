<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->string('type')->default('company');
            $table->foreignId('parent_id')->nullable()->constrained('workspaces')->restrictOnDelete();
        });

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('completed_at')->nullable();
        });

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->timestamp('sending_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('campaign_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('campaign_id');
            $table->string('original_name');
            $table->string('disk_path')->unique();
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
            $table->foreign(['workspace_id', 'campaign_id'])
                ->references(['workspace_id', 'id'])
                ->on('campaigns')
                ->cascadeOnDelete();
            $table->index(['workspace_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_attachments');

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'status']);
            $table->dropColumn(['sending_at', 'sent_at', 'failed_at', 'failure_reason']);
        });

        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropColumn(['queued_at', 'completed_at']);
        });

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('type');
        });
    }
};
