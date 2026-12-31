<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    protected $fillable = [
        'workspace_id',
        'email',
        'canonical_email',
        'first_name',
        'last_name',
        'company',
        'tags',
        'status',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function consentEvents(): HasMany
    {
        return $this->hasMany(ConsentEvent::class);
    }

    public function latestConsent(): HasOne
    {
        return $this->hasOne(ConsentEvent::class)->latestOfMany('occurred_at');
    }

    public function latestConsentEvent(): ?ConsentEvent
    {
        return $this->relationLoaded('latestConsent')
            ? $this->getRelation('latestConsent')
            : $this->latestConsent()->first();
    }

    public function isMarketingEligible(): bool
    {
        $latest = $this->latestConsentEvent();

        return $this->status === 'subscribed'
            && $latest?->status === 'granted'
            && $latest?->purpose === 'marketing';
    }
}
