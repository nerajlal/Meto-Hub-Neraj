<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandingAnalyticsSession extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'visitor_id',
        'request_id',
        'source_category',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'has_fbclid',
        'referrer_host',
        'device',
        'browser',
        'classification',
        'loaded',
        'visible',
        'interacted',
        'active_ms',
        'max_scroll_depth',
        'get_started_clicked',
        'first_cta_source',
        'wizard_opened',
        'wizard_step_reached',
        'step1_completed',
        'step2_completed',
        'fields_focused_count',
        'fields_filled_count',
        'submission_attempted',
        'converted',
        'converted_tenant_id',
        'started_at',
        'last_seen_at',
    ];

    protected $casts = [
        'has_fbclid' => 'boolean',
        'loaded' => 'boolean',
        'visible' => 'boolean',
        'interacted' => 'boolean',
        'get_started_clicked' => 'boolean',
        'wizard_opened' => 'boolean',
        'step1_completed' => 'boolean',
        'step2_completed' => 'boolean',
        'submission_attempted' => 'boolean',
        'converted' => 'boolean',
        'started_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(LandingAnalyticsVisitor::class, 'visitor_id');
    }

    public function requestRecord(): BelongsTo
    {
        return $this->belongsTo(LandingAnalyticsRequest::class, 'request_id');
    }

    public function convertedTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'converted_tenant_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LandingAnalyticsEvent::class, 'session_id');
    }
}
