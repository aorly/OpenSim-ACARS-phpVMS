# Pilot scenery delivery to the frontend

Status: proposed implementation plan, 11 December 2026. Documentation only; no new upload, map endpoint, sharing permission or frontend feature is enabled by this document.

## Product decision

Deliver two distinct products, not downloadable scenery packages:

1. **Installed-airport inventory:** show the signed-in pilot which airports ACARS detected in each simulator. Use it in the profile, finder, dispatch and briefing.
2. **Optional personal airport overlay:** display permitted, normalized airport geometry on the website map, matching the pilot's simulator where available. Keep raw scenery packages, textures, models, local paths and navigation databases on the pilot's computer.

Inventory is the first implementation batch. Geometry requires a separately reviewed client/server contract and explicit pilot opt-in. Do not silently turn an inventory sync into geometry upload, public distribution or airline-wide sharing. Shared geometry remains out of scope until the source's sharing permission is established. This plan does not authorize removal of existing hosted navigation services; website AIRAC withdrawal is a separate task.

## Verified current implementation

- `SceneryController::sync()` accepts simulator, scan hash, scan time and up to 20,000 airport entries containing ICAO and optional addon/official tier. It replaces that pilot/simulator inventory in a database transaction; an unchanged hash returns without replacing it.
- `SceneryController::list()` returns the authenticated pilot's inventory and ICAO list. Default route: `GET /api/v1/acars/pilot/scenery`; synchronization uses POST at the same path. API prefix is configurable.
- Tables: `jgo_acars_pilot_scenery` and `jgo_acars_pilot_scenery_scans`.
- `AcarsProfileController::loadSceneryData()` joins the inventory with host airport names/countries and scan metadata. `/acars/profile/scenery` already renders the classic owner view.
- `/api/v1/acars/stand?layout=1&icao=...` currently reads the optional host `AiracManager` ground-layout service. It is not a pilot-uploaded simulator layout.
- The standalone module must remain usable without the JetsGo React application or AiracManager. The website integration should be an adapter over module services.
- Desktop extraction and permission behavior must be checked in the current client before implementing geometry delivery. Existing desktop map screenshots alone do not prove a server upload contract exists.

## Batch 1 — private inventory in React

Extract an `AcarsSceneryInventory` service used by both the existing classic controller and a session-authenticated JSON endpoint. Keep desktop API authentication unchanged. React must not store or expose a desktop API key; use the existing website session and normal CSRF protection for mutations.

Proposed browser endpoint: `GET /acars/profile/scenery/data?simulator=msfs2024&q=LPPR&page=1&per_page=50`.

Return an explicit schema version, available simulators, selected simulator, per-simulator revision, server receipt time, reported scan time, count, paginated airport rows and next-page metadata. Include ICAO even when the host airport catalog cannot resolve it. Never default an unknown airport to a different airport.

UI placement:

| Surface | Presentation |
| --- | --- |
| Own profile | My scenery: simulator selector, airport/name search, addon/official badge, last successful sync, ACARS scan instructions |
| Flight finder | Optional “Installed scenery” preference and departure/arrival badges; preserve simulator/filter on list/map switching |
| Dispatch | Compact scenery availability for each airport; informational, never an aircraft eligibility blocker |
| Briefing | Airport-specific scenery/source information alongside existing airport map controls |

States must distinguish never scanned, successful empty scan, unavailable module, stale inventory, loading and failed refresh. “Detected in your last scan” is accurate; “Installed now” is not guaranteed. Default stale threshold: 30 days, configurable and informational only. A website refresh cannot scan a remote PC: instruct the pilot to Scan & Sync in ACARS, then refresh the inventory.

Do filtering/ranking on the server before pagination. Scenery preference must not bypass flight calendar, rank, aircraft or booking eligibility. An empty inventory must not silently hide all flights. Inventory changes do not reserve or relocate anything.

Sync hardening before release: define complete versus partial scans, require a monotonic revision or equivalent conflict guard, serialize replacement per pilot/simulator, retain the previous good inventory after failure, and deliberately support a complete empty scan. Keep a backward-compatible path for existing clients. Reported scan time is metadata, not trusted ordering authority. Allow pilots to clear their server inventory with a confirmed owner-scoped POST; explain that another ACARS sync can repopulate it.

## Batch 2 — opt-in geometry ingestion

Proposed flow:

```text
ACARS local sources -> normalized, bounded airport snapshot -> private upload
                    -> validation/quarantine -> private immutable revision
                    -> owner-authorized manifest -> airport map overlay
```

Upload only on a successful extraction whose revision changed, initially for departure/arrival airports requested by the pilot. Do not upload the entire installed scenery library. Use a retryable background job; failure must not block flight tracking or submission. Preserve the previous valid revision until validation succeeds.

Suggested versioned payload:

- schema version, simulator, ICAO, source kind and optional source cycle;
- extraction time, extractor version, revision/content hash and geographic bounds;
- source/permission declaration and a per-layer availability/truncation summary;
- WGS84 GeoJSON layers for runway outlines, taxiway surfaces, taxiway centerlines, stands, aprons and building footprints;
- separate taxi graph with stable node/edge IDs, actual taxiway designators and known restrictions. Do not manufacture A1/A2 labels or treat stand IDs as taxiway names.

Buildings should be simplified two-dimensional footprints with holes preserved, not projected interior mesh triangles. Retain the source of each layer and never merge conflicting airport revisions invisibly. SID/STAR data is a separate navigation product: airport geometry cannot supply it. Do not upload a local Little Navmap/AIRAC database as part of this feature. Procedure display needs an independently permitted source and its own cycle/provenance.

Initial proposed limits to validate against real fixtures: one airport per request, 5 MB compressed / 25 MB decoded, 100,000 coordinates, 10,000 features, two concurrent uploads per pilot, 200 MB per-pilot retained quota. Reject unsupported schema, nonfinite/out-of-range coordinates, invalid rings, oversized text and implausible geometry outside the airport envelope. Reject archives and executable or HTML content; bounded gzip JSON only. Escape labels at render time. Hash canonical validated data on the server; a client hash is not authority.

Store private objects outside the public webroot and Git. Add a revision table with owner, simulator, airport, schema, hash, byte size, received time, validation result, permission/source metadata and object key. New schema migrations require the normal separately reviewed migration release; the current no-database-change module updater must not silently install them.

## Batch 3 — browser map delivery

Proposed contracts (not existing routes):

- Authenticated `GET /acars/profile/scenery/airports/{icao}/manifest?simulator=...` selects an explicitly owned, validated revision and lists available layers, bounds, source, timestamp and hash.
- Authenticated `GET /acars/profile/scenery/revisions/{revision}/layers/{layer}` streams a bounded simplified GeoJSON layer after owner authorization. For initial release avoid public object URLs/CDN caching.
- A confirmed owner-scoped deletion removes geometry and revisions; it does not delete the simulator's installed package. Admin access must use an explicit permission and leave an audit event.

Use the existing map renderer rather than another map panel: add ground layers only when that airport is selected/visible at useful zoom. Fetch metadata first, cancel obsolete requests on airport changes, reuse in-memory data by owner + simulator + airport + revision and discard it on logout/account switch. Private ETags may avoid retransmission, but shared caches and service-worker persistence must not leak another pilot's geometry. Start with GeoJSON; introduce private vector tiles only if measured payload/rendering limits justify them.

Layer order: basemap, aprons/taxiway surfaces, runway surfaces, building footprints, taxiway centerlines, cleared taxi route, labels, live aircraft. Provide source selector and opacity controls. Avoid doubled overlapping centerlines when switching sources. Zoom should change simplification/label density without moving building footprints. Manual pan disengages Follow; explicit Follow recenters. Keep the route/aircraft visible if optional scenery fails.

Use the selected revision's taxi graph for stand-to-runway route proposals. Redraw after stand, runway or clearance changes. Respect graph connectivity and recorded restrictions; unknown one-way/closure/aircraft-clearance data must remain unknown. No valid graph means “Taxi route unavailable”, not a straight line labeled as a taxi clearance. This is simulator planning information, not an ATC clearance.

Fallback order: selected pilot/simulator geometry -> explicitly permitted host reference -> basemap with airport markers and “Ground layout unavailable”. Never silently substitute another pilot's scenery. An offline desktop is not required once an opted-in snapshot has been validated, but the website must show that it is a stored snapshot rather than a live simulator feed.

## Ownership, lifecycle and operations

- Default scope is the authenticated owner. Other pilots and public profile viewers receive neither inventory nor geometry.
- Pilot opt-out stops future uploads; separately offer deletion of existing snapshots. Retain current and previous successful revision by default and remove superseded/quarantined blobs with a scheduled retention job (initial proposal: 30 days).
- Add admin diagnostics for last success/failure, reason, schema, size, revision and retry guidance; do not expose local filesystem paths or original model names.
- Maintain a feature flag per stage and simulator. Disabling overlays immediately restores the existing map, without deleting recorded flights or changing scoring.
- Pilot consent is a product choice, not proof that a third-party source permits redistribution. Unsupported/restricted source adapters stay local-only until reviewed. Do not promise universal scenery compatibility.

## Acceptance and rollout

1. Inventory service/API tests: owner isolation, both simulators at one ICAO, unknown ICAO, pagination/filtering, stale/empty/missing-module states, failed/partial/stale scan preservation and concurrent sync.
2. React: own profile + finder + dispatch + briefing; session expiry; filters survive view switching; both themes, keyboard and tablet layouts. No classic-navigation cutover.
3. Geometry receiver: size/decompression limits, invalid coordinates/rings, schema downgrade, duplicate revision, interruption/retry, quota and no partial publication. Verify no assets/paths/keys enter Git or public storage.
4. Maps: LPPR and LPPT fixtures checked against simulator scenery; terminal/hangar placement stable across zoom, correct taxiway labels, source switching without doubled lines, aircraft follow/pan, disconnected taxi graph and missing building layers. Keep assertions of precision limited to checked sources.
5. Isolation/deletion: another authenticated pilot cannot enumerate/download a revision, copied URLs do not grant access, logout clears frontend cache and deletion revokes access.
6. Roll out inventory first. Geometry is an opt-in beta for the owner before wider availability. Record actual client versions, performance and source limitations. Rollback via feature flags preserves previous valid data.

## Next implementation task

Implement Batch 1 end to end using the existing inventory, including sync hardening, a reusable module service, session JSON projection and the four React surfaces. No new scenery binaries, geometry upload or AIRAC redistribution in that batch. Before Batch 2, inspect current ACARS extraction formats and agree on supported source adapters and payload fixtures.
