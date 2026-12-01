<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandingAnalyticsVisitor extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'browser_id',
        'storage_mode',
        'first_source_category',
        'first_utm_source',
        'first_utm_medium',
        'first_utm_campaign',
        'first_utm_content',
        'first_referrer_host',
        'first_device',
        'first_browser',
        'first_seen_at',
        'last_seen_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function sessions(): HasMany
    {
        return $this->hasMany(LandingAnalyticsSession::class, 'visitor_id');
    }
}
