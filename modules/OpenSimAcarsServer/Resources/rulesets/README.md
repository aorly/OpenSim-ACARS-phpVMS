# Operational rules · v1

Created and activated on 2 December 2026 in the existing ACARS admin manager. The reusable configuration is [operational-v1.json](operational-v1.json). Its `version` identifies this saved set; the live API derives its own content-based policy version/hash.

Start at **100 flight-score points**. Seven rules deduct points; eleven create review events only. This is the ACARS flight score, separate from the pilot's career-points balance. No rule automatically rejects a report or grants repeatable point rewards.

## Scoring rules

| Rule | Trigger | Sustained time | Deduction |
|---|---|---:|---:|
| Airspeed below 10,000 ft | Airborne, IAS above 260 kt below 10,000 ft MSL | 10 s | −5 |
| Landing lights | Airborne below 10,000 ft MSL with landing lights off | 15 s | −2 |
| Touchdown severity | Touchdown VS below −500 ft/min **or** touchdown G above 2.1 | At touchdown | −15 |
| Unexpected fuel | Accumulated unexpected fuel added above 150 kg while airborne | On detection | −10, warning |
| Fast taxi | Groundspeed above 35 kt during taxi, outside pushback | 15 s | −2 |
| Parking brake while moving | Parking brake on above 5 kt during taxi | 5 s | −2 |
| Stall warning | Stall warning active while airborne | 3 s | −5 |

Paused samples are excluded from the airspeed, light, fuel, taxi, parking-brake and stall checks. Phase restrictions are part of each rule, so taxi checks do not apply to takeoff roll. The existing client only supports one flat all/any group: touchdown's two alternatives use `any`.

Every rule has an **86,400-second repeat cooldown**. That prevents repeated deductions from a persistent event during a normal flight; it is not an unlimited per-flight occurrence cap. Timing and cooldown run in the client. A 150 kg accumulated fuel threshold is a screening tolerance, not proof of cheating.

## Review events · zero points

| Event | Trigger / context |
|---|---|
| Aircraft overspeed warning | Airborne warning for 5 s. Zero additional deduction avoids stacking with the low-altitude speed rule. |
| Large low-altitude bank | Absolute bank above 35° between 100 and 1,000 ft AGL for 5 s in climb/approach/go-around. |
| High descent rate on approach | Below −1,200 ft/min between 200 and 1,000 ft AGL for 5 s. One stabilization indicator, not a full approach assessment. |
| Negative G | Below 0 G airborne for 2 s. |
| Slew airborne | Slew active while airborne for 2 s. |
| Accelerated simulation | Simulation rate above 1.1 for 10 s, excluding pause. |
| Simulator crash flag | Flag recorded; scenery/contact errors still require review. |
| Arrival away from destination | Destination indication false and arrival more than 5 nmi away during taxi-in/shutdown. A diversion can be the correct decision. |
| Bounce | Bounce count above zero. No duplicate hard-landing deduction. |
| Go-around | Go-around count above zero. A safe go-around is never penalized. |
| Fast pushback | Pushback active above 8 kt for 8 s. Review only while add-on mappings are being validated. |

## Still disabled

Twenty other library entries remain disabled: beacon, strobes, seatbelt/turbulence-sign checks, gear-on-final, pitch-derived tailstrike, and the new spoilers/autobrake/reverse/flaps/STD/packs/batteries/turnoff/GSX checks. Reasons include aircraft applicability, unavailable signals and unverified released-client support. A fixed-gear aircraft or missing GSX installation must not be interpreted as a procedural failure.

These are virtual-airline screening policies, not universal aircraft operating limitations. Review aircraft SOP, ATC clearances, minimum safe speeds, abnormal procedures and telemetry mapping when handling exceptions. Do not equate G/vertical speed alone with certified structural damage.

## Editing and verification

Use **Administration → OpenSim ACARS → Flight rules**. Export before editing; each rule has a stable key, phases, typed conditions, minimum duration, cooldown and score adjustment. Keep observations at severity `info` / zero points. The saved JSON includes `sort_order` for the manager; it is configuration documentation, not a database import or public API endpoint.

All 18 live rules were expanded and checked after saving: seven scoring / eleven informational, all with 24-hour cooldown; 20 remaining entries were verified disabled. Core phase lists were checked. Existing reports, flight state, finances and career points were not recalculated or changed. The new policy takes effect when the client next loads rules; an already-running flight may retain its starting policy.

Run the isolated checks from the repository root using the installed compatible PHP runtime:

```powershell
& 'tmp/phpvms-7012-php83/php.exe' -d extension_dir='H:/jetsgo portugal/tmp/phpvms-7012-php83/ext' -d extension=pdo_sqlite -d extension=mbstring tests/Standalone/AcarsOperationalRulesetTest.php
```

The tests cover server validation, rule counts/scoring separation, supported metrics, cooldown/rejection policy, normal-flight examples, threshold boundaries, pause/ground exclusions and non-penalizing safety decisions. No new simulator flight was flown for this configuration change. Future refinements should add nullable capability-aware signals and real per-flight deduplication to the client before activating the gated aircraft-specific procedures.
