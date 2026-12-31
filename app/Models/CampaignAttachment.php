<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignAttachment extends Model
{
    protected $fillable = [
        'workspace_id',
        'campaign_id',
        'original_name',
        'disk_path',
        'mime_type',
        'size_bytes',
        'is_inline',
    ];

    protected function casts(): array
    {
        return [
            'is_inline' => 'boolean',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
