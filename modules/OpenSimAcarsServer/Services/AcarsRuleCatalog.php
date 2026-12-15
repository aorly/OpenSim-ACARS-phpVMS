<?php
namespace Modules\OpenSimAcarsServer\Services;

/** Contract checked against OpenSim-Acars flightEngine.ts; candidates never imply client support. */
class AcarsRuleCatalog
{
    public const PHASES = ['boarding','pushback','taxi_out','takeoff','climb','cruise','descent','approach','go_around','landing','taxi_in','shutdown'];
    public const OPERATORS = ['lt','lte','gt','gte','eq','neq'];

    public function metrics(): array
    {
        $numbers = [
            'altitude_msl_ft'=>'Altitude MSL · ft','altitude_agl_ft'=>'Altitude AGL · ft','ias_kt'=>'Indicated airspeed · kt','gs_kt'=>'Groundspeed · kt','vs_fpm'=>'Vertical speed · ft/min',
            'pitch_deg'=>'Pitch · deg (verify simulator sign)','bank_deg'=>'Bank · deg','abs_bank_deg'=>'Absolute bank · deg','g_force'=>'Load factor · G','peak_g_force'=>'Peak load factor · G',
            'flaps_index'=>'Flap handle index','sim_rate'=>'Simulation rate','fuel_kg'=>'Fuel · kg','fuel_delta_kg'=>'Fuel change since previous sample · kg','unexpected_fuel_added_kg'=>'Accumulated unexpected fuel · kg',
            'altimeter_qnh_hpa'=>'Altimeter setting · hPa','wind_speed_kt'=>'Wind speed · kt','com1_mhz'=>'COM1 · MHz','com2_mhz'=>'COM2 · MHz','nav1_mhz'=>'NAV1 · MHz','nav2_mhz'=>'NAV2 · MHz',
            'transponder_mode'=>'Transponder mode (0 off, 1 standby, 2 test, 3 on, 4 ALT, 5 ground)','arrival_distance_nm'=>'Destination distance · nmi','touchdown_vs_fpm'=>'Touchdown vertical speed · ft/min',
            'touchdown_g_force'=>'Touchdown load factor · G','bounce_count'=>'Bounce count','go_around_count'=>'Go-around count',
        ];
        $booleans = [
            'on_ground'=>'On ground','parking_brake'=>'Parking brake','engines_running'=>'Engines running','pushback_active'=>'Pushback active','apu_on'=>'APU on','autopilot_on'=>'Autopilot on',
            'gear_down'=>'Gear handle down','landing_lights_on'=>'Landing lights on','beacon_lights_on'=>'Beacon on','strobe_lights_on'=>'Strobes on','taxi_lights_on'=>'Taxi lights on','nav_lights_on'=>'Navigation lights on',
            'seatbelts_on'=>'Seatbelt sign on','turbulence_active'=>'Derived turbulence detection','tailstrike'=>'Derived tailstrike flag (pitch heuristic)','stall_warning'=>'Stall warning','overspeed_warning'=>'Overspeed warning',
            'crash_flag'=>'Simulator crash flag','is_slew'=>'Slew active','is_paused'=>'Simulator paused','landed_at_destination'=>'Landed at booked destination',
        ];
        $out=[];
        foreach (['number'=>$numbers,'boolean'=>$booleans] as $type=>$items) foreach ($items as $key=>$label) $out[$key]=['label'=>$label,'type'=>$type,'supported'=>true];
        // Raw SimVars/L-Vars alone do not make a signal available to evaluateRules().
        foreach ([
            'spoilers_armed'=>['Spoilers armed · SPOILERS ARMED / Fenix S_PED_SPOILER_ARM','boolean'],
            'spoilers_pct'=>['Spoiler handle · percent','number'],'autobrake_level'=>['Autobrake selection · AUTO BRAKE SWITCH CB','number'],
            'reversers_engaged'=>['Reverse thrust engaged · either engine','boolean'],'flaps_pct'=>['Trailing-edge flap extension · percent','number'],
            'gsx_boarding_total'=>['GSX passengers boarding total','number'],'gsx_deboarding_total'=>['GSX passengers deboarding total','number'],
            'gsx_jetway_state'=>['GSX jetway state · verify GSX enum','number'],'gsx_gpu_state'=>['GSX GPU state · verify GSX enum','number'],'gsx_chocks_state'=>['GSX chocks state · verify GSX enum','number'],
            'baro_std'=>['Fenix captain baro STD','boolean'],'pack_1_on'=>['Fenix pneumatic pack 1','boolean'],'pack_2_on'=>['Fenix pneumatic pack 2','boolean'],
            'battery_1_on'=>['Fenix battery 1','boolean'],'battery_2_on'=>['Fenix battery 2','boolean'],'runway_turnoff_lights_on'=>['Fenix runway turnoff lights','boolean'],
        ] as $key=>[$label,$type]) $out[$key]=['label'=>$label,'type'=>$type,'supported'=>false];
        return $out;
    }

    public function templates(): array
    {
        $air=['takeoff','climb','cruise','descent','approach','go_around','landing'];
        $c=fn($metric,$op,$value)=>compact('metric','op','value');
        $r=function($id,$name,$category,$phases,$clauses,$points,$duration,$note,$match='all') {
            return ['id'=>$id,'name'=>$name,'category'=>$category,'enabled'=>false,'phases'=>$phases,'condition'=>[$match=>$clauses],
                'points'=>$points,'severity'=>$points<0?'penalty':'info','min_duration_sec'=>$duration,'cooldown_sec'=>86400,'note'=>$note];
        };
        $rules=[
            $r('max_speed_below_10k','Airspeed above 260 kt below 10,000 ft','Flight envelope',['climb','cruise','descent','approach','go_around'],[$c('altitude_msl_ft','lt',10000),$c('ias_kt','gt',260),$c('is_paused','eq',false)],-5,10,'Airline planning policy with a 10 kt tolerance. ATC clearances/minimum safe speeds are not recorded; review exceptions.'),
            $r('landing_lights_below_10k','Landing lights below 10,000 ft','Lights',$air,[$c('altitude_msl_ft','lt',10000),$c('landing_lights_on','eq',false),$c('is_paused','eq',false)],-2,15,'Verify the aircraft light mapping. High-elevation operations and aircraft-specific procedures may need a custom limit.'),
            $r('hard_landing','Touchdown severity review','Approach & landing',['landing'],[$c('touchdown_vs_fpm','lt',-500),$c('touchdown_g_force','gt',2.1)],-15,0,'24-hour cooldown. Vertical speed/G alone is not certified structural damage; assess aircraft type and conditions.','any'),
            $r('no_in_flight_refuel','Unexpected fuel added in flight — review','Integrity',$air,[$c('unexpected_fuel_added_kg','gt',150),$c('on_ground','eq',false),$c('is_paused','eq',false)],-10,0,'Uses the client accumulated unexpected-fuel signal, not one noisy frame. Human review; no automatic rejection.'),
            $r('taxi_speed_high','Sustained fast taxi','Ground',['taxi_out','taxi_in'],[$c('on_ground','eq',true),$c('gs_kt','gt',35),$c('pushback_active','eq',false),$c('is_paused','eq',false)],-2,15,'35 kt for 15 seconds; takeoff roll excluded. Airport/aircraft limits can be stricter.'),
            $r('pushback_speed_high','Excessive pushback speed','Ground',['pushback'],[$c('pushback_active','eq',true),$c('gs_kt','gt',8),$c('is_paused','eq',false)],-2,8,'Verify GSX/custom pushback mapping before enabling.'),
            $r('parking_brake_taxi','Parking brake while moving','Ground',['taxi_out','taxi_in'],[$c('parking_brake','eq',true),$c('gs_kt','gt',5),$c('is_paused','eq',false)],-2,5,'Filter momentary brake/release transitions.'),
            $r('beacon_engines','Beacon with engines running','Lights',['boarding','pushback','taxi_out','taxi_in'],[$c('engines_running','eq',true),$c('beacon_lights_on','eq',false),$c('is_paused','eq',false)],-2,20,'Aircraft-profile dependent. Some add-ons do not map lights to native SimVars.'),
            $r('strobes_takeoff','Strobes during takeoff','Lights',['takeoff'],[$c('ias_kt','gt',70),$c('strobe_lights_on','eq',false),$c('is_paused','eq',false)],-2,8,'Verify profile mapping and local SOP. Cloud/reflection procedures are not captured.'),
            $r('seatbelts_low_altitude','Seatbelt sign at low altitude','Cabin',$air,[$c('altitude_msl_ft','lt',10000),$c('seatbelts_on','eq',false),$c('is_paused','eq',false)],-2,20,'Airliner policy only. Do not enable for aircraft without a seatbelt-sign signal.'),
            $r('turbulence_seatbelts','Seatbelt sign during detected turbulence','Cabin',['climb','cruise','descent'],[$c('turbulence_active','eq',true),$c('seatbelts_on','eq',false),$c('is_paused','eq',false)],-3,15,'Turbulence is a G-variation heuristic; avoid overlap with low-altitude seatbelt deductions.'),
            $r('bank_low_altitude','Large bank at low height — review','Flight envelope',['climb','approach','go_around'],[$c('altitude_agl_ft','lt',1000),$c('altitude_agl_ft','gt',100),$c('abs_bank_deg','gt',35),$c('is_paused','eq',false)],0,5,'Review terrain, circling and aircraft procedures; no blanket penalty.'),
            $r('descent_rate_low','High descent rate on approach — review','Approach & landing',['approach'],[$c('altitude_agl_ft','lt',1000),$c('altitude_agl_ft','gt',200),$c('vs_fpm','lt',-1200),$c('is_paused','eq',false)],0,5,'One component of stabilization, not a complete stable-approach assessment.'),
            $r('gear_approach','Gear indication on final — review','Approach & landing',['approach'],[$c('altitude_agl_ft','lt',500),$c('altitude_agl_ft','gt',100),$c('gear_down','eq',false),$c('is_paused','eq',false)],0,5,'Retractable gear only; fixed-gear aircraft must not be penalized.'),
            $r('stall_warning','Sustained stall warning','Flight envelope',$air,[$c('stall_warning','eq',true),$c('on_ground','eq',false),$c('is_paused','eq',false)],-5,3,'Simulator warning, not a type-specific aerodynamic diagnosis.'),
            $r('overspeed_warning','Aircraft overspeed warning','Flight envelope',$air,[$c('overspeed_warning','eq',true),$c('on_ground','eq',false),$c('is_paused','eq',false)],-5,5,'Can overlap the below-10,000-ft limit. Review one occurrence rather than stacking penalties.'),
            $r('negative_g','Negative G excursion — review','Flight envelope',$air,[$c('g_force','lt',0),$c('on_ground','eq',false),$c('is_paused','eq',false)],0,2,'Turbulence, aerobatic/training flights and transient telemetry need context.'),
            $r('slew_in_flight','Slew used airborne — review','Integrity',$air,[$c('is_slew','eq',true),$c('on_ground','eq',false)],0,2,'Review simulator recovery/testing before applying any penalty.'),
            $r('simulation_rate_high','Accelerated simulation — review','Integrity',$air,[$c('sim_rate','gt',1.1),$c('is_paused','eq',false)],0,10,'Acceleration policy varies by mission. Paused samples excluded.'),
            $r('crash_reported','Simulator crash flag — review','Integrity',$air,[$c('crash_flag','eq',true)],0,0,'A simulator flag can be scenery/contact error. No automatic rejection.'),
            $r('wrong_arrival_airport','Arrival away from booked destination','Approach & landing',['taxi_in','shutdown'],[$c('landed_at_destination','eq',false),$c('arrival_distance_nm','gt',5)],0,0,'Diversions may be appropriate. Review alternate/weather/emergency; never punish a safe diversion automatically.'),
            $r('bounce_review','Bounce recorded — review','Approach & landing',['landing','taxi_in'],[$c('bounce_count','gt',0)],0,0,'Review touchdown trace. Do not duplicate the hard-landing penalty.'),
            $r('go_around_review','Go-around recorded','Approach & landing',['go_around','landing','taxi_in'],[$c('go_around_count','gt',0)],0,0,'A go-around is a safety decision, not a negative scoring event.'),
            $r('tailstrike_review','Tailstrike heuristic — review','Approach & landing',['takeoff','landing'],[$c('tailstrike','eq',true)],0,0,'Client currently derives this from pitch >11° on the ground. Sign, geometry and type are not verified; keep disabled.'),
            $r('spoilers_approach','Spoilers armed on approach','Systems',['approach'],[$c('altitude_agl_ft','lt',1000),$c('altitude_agl_ft','gt',200),$c('spoilers_armed','eq',false)],0,5,'Needs normalized spoiler telemetry and aircraft-specific mapping; do not activate from raw registration alone.'),
            $r('spoilers_rollout','Spoiler deployment on rollout','Systems',['landing'],[$c('on_ground','eq',true),$c('gs_kt','gt',60),$c('spoilers_pct','lt',10)],0,3,'Allow deployment delay. Requires normalized live spoiler percentage.'),
            $r('autobrake_landing','Landing autobrake selection — review','Systems',['approach'],[$c('altitude_agl_ft','lt',1000),$c('autobrake_level','eq',0)],0,5,'Manual braking can be valid. Verify aircraft-specific enum, not a universal penalty.'),
            $r('reversers_rollout','Reverse-thrust observation','Systems',['landing'],[$c('on_ground','eq',true),$c('gs_kt','gt',60),$c('reversers_engaged','eq',false)],0,5,'Reverse thrust can be restricted or unnecessary. Informational only.'),
            $r('flaps_landing','Flap-extension indication — review','Systems',['approach'],[$c('altitude_agl_ft','lt',500),$c('flaps_pct','eq',0)],0,5,'Requires normalized aircraft flaps; abnormal/no-flap approaches may be intentional.'),
            $r('baro_std_high','Standard barometer above high altitude — review','Systems',['climb','cruise'],[$c('altitude_msl_ft','gt',18000),$c('baro_std','eq',false)],0,10,'18000 ft is a configurable screening level, not a global transition altitude. Needs Fenix profile support.'),
            $r('packs_cruise','Both packs off in cruise — review','Systems',['cruise'],[$c('altitude_msl_ft','gt',15000),$c('pack_1_on','eq',false),$c('pack_2_on','eq',false)],0,30,'Verify Fenix L-Var semantics and abnormal procedures.'),
            $r('batteries_flight','Both batteries off airborne — review','Systems',$air,[$c('on_ground','eq',false),$c('battery_1_on','eq',false),$c('battery_2_on','eq',false)],0,10,'Requires normalized Fenix battery selectors. Emergency procedures are not captured.'),
            $r('turnoff_taxi','Runway turnoff lights during taxi — observation','Systems',['taxi_out','taxi_in'],[$c('runway_turnoff_lights_on','eq',false),$c('gs_kt','gt',5)],0,15,'Optional aircraft/local SOP, not a universal requirement.'),
            $r('gsx_boarding','GSX boarding count observed','Ground',['boarding'],[$c('gsx_boarding_total','gt',0)],0,0,'GSX/WASM availability required; observation, not an earned-point event.'),
            $r('gsx_deboarding','GSX deboarding count observed','Ground',['taxi_in','shutdown'],[$c('gsx_deboarding_total','gt',0)],0,0,'Counts represent reported GSX activity, not passenger satisfaction.'),
            $r('gsx_chocks','GSX chocks during movement — review','Ground',['pushback','taxi_out'],[$c('gsx_chocks_state','gt',0),$c('gs_kt','gt',2)],0,5,'Verify GSX state enum before activation.'),
            $r('gsx_jetway','GSX jetway during movement — review','Ground',['pushback','taxi_out'],[$c('gsx_jetway_state','gt',0),$c('gs_kt','gt',2)],0,5,'Verify GSX state enum: active state is not necessarily connected.'),
            $r('gsx_gpu','GSX GPU during movement — review','Ground',['pushback','taxi_out'],[$c('gsx_gpu_state','gt',0),$c('gs_kt','gt',2)],0,5,'Verify GSX state enum and model connection state.'),
        ];
        return array_column($rules,null,'id');
    }
}
