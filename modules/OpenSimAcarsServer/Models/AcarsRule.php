<?php

namespace Modules\OpenSimAcarsServer\Models;

use Illuminate\Database\Eloquent\Model;

class AcarsRule extends Model
{
    protected $table = 'jgo_acars_rules';

    protected $fillable = [
        'rule_key',
        'name',
        'enabled',
        'phases',
        'condition',
        'min_duration_sec',
        'cooldown_sec',
        'severity',
        'points',
        'sort_order',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'phases' => 'array',
        'condition' => 'array',
        'min_duration_sec' => 'integer',
        'cooldown_sec' => 'integer',
        'points' => 'integer',
        'sort_order' => 'integer',
    ];
}
