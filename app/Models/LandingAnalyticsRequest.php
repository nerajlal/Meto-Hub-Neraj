<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingAnalyticsRequest extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'request_uuid',
        'landing_path',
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
        'requested_at',
    ];

    protected $casts = [
        'has_fbclid' => 'boolean',
        'requested_at' => 'datetime',
    ];
}
