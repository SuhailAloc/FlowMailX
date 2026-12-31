<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_attachments', function (Blueprint $table): void {
            $table->boolean('is_inline')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('campaign_attachments', function (Blueprint $table): void {
            $table->dropColumn('is_inline');
        });
    }
};
