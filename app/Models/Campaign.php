<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    protected $fillable = [
        'workspace_id',
        'created_by',
        'name',
        'subject',
        'body',
        'audience_tag',
        'status',
        'simulated_at',
        'queued_at',
        'scheduled_at',
        'scheduled_timezone',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'simulated_at' => 'datetime',
            'queued_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CampaignAttachment::class)->orderBy('id');
    }
}
