<?php

namespace Modules\OpenSimAcarsServer\Services;

use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

/** Versioned, bounded telemetry envelope. Legacy twelve-column recordings remain readable. */
class AcarsRecordingService
{
    public function normalize(array $payload): array
    {
        foreach (['summary','departure_metrics','landing_metrics','oooi'] as $key) if (isset($payload[$key])&&!is_array($payload[$key])) $this->invalid('Flight summary must be an object.');
        Validator::make($payload,[
            'summary'=>'required|array','summary.flight_time_sec'=>'required|numeric|min:0|max:172800',
            'summary.fuel_used_kg'=>'nullable|numeric|min:0|max:100000000',
            'summary.distance_nm'=>'nullable|numeric|min:0|max:1000000',
            'oooi'=>'nullable|array','departure_metrics'=>'nullable|array','landing_metrics'=>'nullable|array',
            'rule_events'=>'nullable|array|max:2000','action_events'=>'nullable|array|max:5000',
        ])->validate();
        if (!isset($payload['phase_traces'])) return $payload;
        $trace = $payload['phase_traces'];
        if (!is_array($trace)) $this->invalid('Recording must be an object.');
        $schema = $trace['recording_schema'] ?? 1;
        if (!in_array($schema, [1,2], true)) $this->invalid('Unsupported recording version.');
        $columns = $trace['columns'] ?? [];
        if (!is_array($columns) || !array_is_list($columns) || count($columns)<12 || count($columns)>64 || count(array_unique($columns, SORT_REGULAR))!==count($columns)) $this->invalid('Recording column header is invalid.');
        foreach ($columns as $column) if (!is_string($column) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $column)) $this->invalid('Recording column name is invalid.');
        if (!in_array('t_ms',$columns,true)) $this->invalid('Recording clock column is missing.');
        $clock = array_search('t_ms',$columns,true);
        $clean = ['recording_schema'=>$schema, 'columns'=>$columns];
        foreach (['departure','approach_landing','whole_flight'] as $name) {
            if (!isset($trace[$name])) continue;
            $segment = $trace[$name];
            if (!is_array($segment) || !is_array($segment['samples'] ?? null) || !array_is_list($segment['samples']) || count($segment['samples'])>12000) $this->invalid('Recording sample limit exceeded.');
            $start = $segment['started_at'] ?? null;
            if ($start!==null && !$this->date($start)) $this->invalid('Recording start time is invalid.');
            if ($segment['samples'] && $start===null) $this->invalid('Recording start time is missing.');
            foreach ($segment['samples'] as $row) {
                if (!is_array($row) || !array_is_list($row) || count($row)!==count($columns)) $this->invalid('Recording row does not match its header.');
                foreach ($row as $value) if ($value!==null && (!is_int($value) && !is_float($value) || !is_finite((float)$value) || abs($value)>1e12)) $this->invalid('Recording contains an invalid measurement.');
                if (!is_numeric($row[$clock]) || $row[$clock]<0 || $row[$clock]>172800000) $this->invalid('Recording elapsed time is invalid.');
            }
            $rate = $segment['sample_hz'] ?? 0;
            if (!is_numeric($rate) || !is_finite((float)$rate) || $rate<0 || $rate>240) $this->invalid('Recording cadence is invalid.');
            $clean[$name] = ['started_at'=>$start, 'sample_hz'=>(float)$rate, 'samples'=>$segment['samples']];
        }
        $quality = is_array($trace['quality'] ?? null) ? $trace['quality'] : [];
        $clean['quality'] = [];
        foreach (['client_version','profile_id','lvar_status'] as $key) if (isset($quality[$key]) && is_string($quality[$key])) $clean['quality'][$key] = mb_substr(strip_tags($quality[$key]),0,100);
        foreach (['metric_sources','metric_availability'] as $key) {
            $clean['quality'][$key] = [];
            foreach (array_slice(is_array($quality[$key] ?? null)?$quality[$key]:[],0,100,true) as $name=>$value) {
                if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',(string)$name)) continue;
                if ($key==='metric_availability' && is_bool($value) || $key==='metric_sources' && in_array($value,['simulator','aircraft_lvar','unavailable'],true)) $clean['quality'][$key][$name]=$value;
            }
        }
        foreach (['lvar_event_limit_reached','whole_flight_limit_reached','departure_limit_reached','approach_limit_reached'] as $key) $clean['quality'][$key]=($quality[$key]??false)===true;
        $events = $trace['lvar_events'] ?? [];
        if (!is_array($events) || !array_is_list($events) || count($events)>4000) $this->invalid('L-Var event limit exceeded.');
        $clean['lvar_events'] = [];
        foreach ($events as $event) {
            if (!is_array($event) || !$this->date($event['timestamp_utc'] ?? null) || !is_array($event['values'] ?? null) || count($event['values'])>128) $this->invalid('L-Var event is invalid.');
            $values=[];
            foreach ($event['values'] as $name=>$value) {
                if (!preg_match('/^[A-Za-z0-9_. -]{1,120}$/D',(string)$name) || $value!==null && ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || abs($value)>1e12)) $this->invalid('L-Var measurement is invalid.');
                $values[$name]=$value;
            }
            $clean['lvar_events'][] = ['timestamp_utc'=>$event['timestamp_utc'],'values'=>$values];
        }
        foreach (['action_events','rule_events'] as $key) if (isset($payload[$key]) && !is_array($payload[$key])) $this->invalid('Flight events must be an array.');
        if (count($payload['action_events'] ?? [])>5000 || count($payload['rule_events'] ?? [])>2000) $this->invalid('Flight event limit exceeded.');
        $payload['phase_traces'] = $clean;
        return $payload;
    }

    private function date($value): bool
    {
        if (!is_string($value) || strlen($value)>50 || !preg_match('/^\d{4}-\d{2}-\d{2}T/',$value)) return false;
        try {$date=new \DateTimeImmutable($value);return (int)$date->format('Y')>=2000 && (int)$date->format('Y')<=2100;} catch (\Throwable $e) {return false;}
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['phase_traces'=>[$message]]);
    }
}
