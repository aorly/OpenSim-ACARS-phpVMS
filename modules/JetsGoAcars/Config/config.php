<?php

return [
    'api_prefix' => 'api/v1/acars',

    'features' => [
        'discord_rpc_enabled' => true,
        'scenery_scanner_enabled' => true,
        'position_interval_sec' => 15,
    ],

    'traces' => [
        'disk' => 'local',
        'directory' => 'acars-traces',
    ],

    'airac' => [
        'default_cycle' => env('JGO_ACARS_AIRAC_CYCLE', '2612'),
        'pack_url' => env('JGO_ACARS_AIRAC_PACK_URL', null),
        'pack_sha256' => env('JGO_ACARS_AIRAC_PACK_SHA256', null),
        'pack_size_bytes' => (int) env('JGO_ACARS_AIRAC_PACK_SIZE', 0),
    ],

    'basemap' => [
        'version' => env('JGO_ACARS_BASEMAP_VERSION', '2026.11'),
        'pmtiles_url' => env('JGO_ACARS_PMTILES_URL', null),
        'pmtiles_sha256' => env('JGO_ACARS_PMTILES_SHA256', null),
    ],

    'discord' => [
        'enabled' => (bool) env('JGO_ACARS_DISCORD_ENABLED', false),
        'mode' => env('JGO_ACARS_DISCORD_MODE', 'both'), // live_board | event_feed | both
        'live_board_channel_id' => env('JGO_ACARS_DISCORD_LIVE_CHANNEL', null),
        'event_feed_channel_id' => env('JGO_ACARS_DISCORD_EVENT_CHANNEL', null),
    ],

    'default_rules' => [
        'version' => '2026.12.01-1',
        'base_score' => 100,
        'rules' => [
            [
                'id' => 'max_speed_below_10k',
                'name' => '250 kt below 10,000 ft',
                'enabled' => true,
                'phases' => ['climb', 'descent', 'approach'],
                'condition' => [
                    'all' => [
                        ['metric' => 'altitude_msl_ft', 'op' => 'lt', 'value' => 10000],
                        ['metric' => 'ias_kt', 'op' => 'gt', 'value' => 260],
                    ],
                ],
                'min_duration_sec' => 10,
                'cooldown_sec' => 60,
                'severity' => 'penalty',
                'points' => -5,
            ],
            [
                'id' => 'landing_lights_below_10k',
                'name' => 'Landing lights required below 10,000 ft',
                'enabled' => true,
                'phases' => ['takeoff', 'climb', 'approach', 'landing'],
                'condition' => [
                    'all' => [
                        ['metric' => 'altitude_msl_ft', 'op' => 'lt', 'value' => 10000],
                        ['metric' => 'landing_lights_on', 'op' => 'eq', 'value' => false],
                    ],
                ],
                'min_duration_sec' => 15,
                'cooldown_sec' => 120,
                'severity' => 'warning',
                'points' => -2,
            ],
            [
                'id' => 'hard_landing',
                'name' => 'Hard Landing',
                'enabled' => true,
                'phases' => ['landing'],
                'condition' => [
                    'any' => [
                        ['metric' => 'touchdown_vs_fpm', 'op' => 'lt', 'value' => -500],
                        ['metric' => 'touchdown_g_force', 'op' => 'gt', 'value' => 2.1],
                    ],
                ],
                'severity' => 'penalty',
                'points' => -15,
            ],
            [
                'id' => 'turbulence_seatbelts',
                'name' => 'Turbulence without Seatbelt Signs ON',
                'enabled' => true,
                'phases' => ['climb', 'cruise', 'descent'],
                'condition' => [
                    'all' => [
                        ['metric' => 'turbulence_active', 'op' => 'eq', 'value' => true],
                        ['metric' => 'seatbelts_on', 'op' => 'eq', 'value' => false],
                    ],
                ],
                'min_duration_sec' => 15,
                'cooldown_sec' => 180,
                'severity' => 'warning',
                'points' => -3,
            ],
            [
                'id' => 'wrong_arrival_airport',
                'name' => 'Landed Away From Booked Destination',
                'enabled' => true,
                'phases' => ['landing', 'taxi_in', 'shutdown'],
                'condition' => [
                    'all' => [
                        ['metric' => 'landed_at_destination', 'op' => 'eq', 'value' => false],
                    ],
                ],
                'min_duration_sec' => 0,
                'cooldown_sec' => 3600,
                'severity' => 'warning',
                'points' => -10,
            ],
            [
                'id' => 'no_in_flight_refuel',
                'name' => 'In-Flight Refueling Detected',
                'enabled' => true,
                'phases' => ['takeoff', 'climb', 'cruise', 'descent', 'approach', 'landing'],
                'condition' => [
                    'all' => [
                        ['metric' => 'fuel_delta_kg', 'op' => 'gt', 'value' => 150],
                    ],
                ],
                'severity' => 'reject',
                'points' => -100,
            ],
        ],
    ],
];
