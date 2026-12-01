<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandingAnalyticsEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'session_id',
        'event_id',
        'kind',
        'target',
        'field_name',
        'step',
        'duration_ms',
        'depth',
        'meta',
        'occurred_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'occurred_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(LandingAnalyticsSession::class, 'session_id');
    }
}
