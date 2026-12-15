<?php

namespace Modules\OpenSimAcarsServer\Models;

use Illuminate\Database\Eloquent\Model;

class AcarsFlightTelemetry extends Model
{
    protected $table = 'jgo_acars_flight_telemetry';

    protected $fillable = [
        'pirep_id',
        'user_id',
        'rules_version',
        'score',
        'oooi',
        'departure_metrics',
        'landing_metrics',
        'rule_events',
        'trace_path',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'score' => 'integer',
        'oooi' => 'array',
        'departure_metrics' => 'array',
        'landing_metrics' => 'array',
        'rule_events' => 'array',
    ];
}
