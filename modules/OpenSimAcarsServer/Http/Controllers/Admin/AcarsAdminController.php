<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\OpenSimAcarsServer\Models\AcarsRule;
use Modules\OpenSimAcarsServer\Services\AcarsDiscordService;
use Modules\OpenSimAcarsServer\Services\AcarsBranding;
use Modules\OpenSimAcarsServer\Services\AcarsRuleService;
use Modules\OpenSimAcarsServer\Services\AcarsRuleCatalog;
use Illuminate\Support\Facades\Log;

class AcarsAdminController extends Controller
{
    public function __construct(
        private readonly AcarsDiscordService $discordService,
        private readonly AcarsRuleService $ruleService,
    ) {
    }

    public function index(Request $request): View
    {
        $input = $request->validate(['recording' => ['nullable','string','regex:/^[A-Za-z0-9-]{1,36}$/D']]);
        $diagnostics = app(\Modules\OpenSimAcarsServer\Services\AcarsDiagnostics::class);
        $recording = null;
        $recordingError = null;
        if (!empty($input['recording'])) {
            try {
                $recording = $diagnostics->inspect($input['recording']);
            } catch (\Throwable $exception) {
                $recordingError = 'This recording could not be inspected. It may be missing, damaged or too large.';
            }
        }
        $hasRulesTable = Schema::hasTable('jgo_acars_rules') && Schema::hasTable('jgo_acars_navigraph_tokens');
        $rules = Schema::hasTable('jgo_acars_rules')
            ? AcarsRule::query()->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        $sceneryStats = [
            'pilots' => 0,
            'airports' => 0,
        ];
        if (Schema::hasTable('jgo_acars_pilot_scenery')) {
            $sceneryStats['pilots'] = DB::table('jgo_acars_pilot_scenery')->distinct('user_id')->count('user_id');
            $sceneryStats['airports'] = DB::table('jgo_acars_pilot_scenery')->distinct('icao')->count('icao');
        }

        return view('jetsgoacars::admin.index', [
            'hasRulesTable' => $hasRulesTable,
            'health' => $diagnostics->overview(),
            'recordings' => $diagnostics->recordings(),
            'recording' => $recording,
            'recordingError' => $recordingError,
            'updates' => app(\Modules\OpenSimAcarsServer\Services\AcarsUpdateService::class)->status(),
            'branding' => app(AcarsBranding::class)->read(),
            'rules' => $rules,
            'catalog' => new AcarsRuleCatalog,
            'manifest' => $this->ruleService->getRuleManifest(),
            'ruleService' => $this->ruleService,
            'discord' => $this->discordService->getSettings(),
            'sceneryStats' => $sceneryStats,
        ]);
    }

    public function saveBranding(Request $request, AcarsBranding $branding): RedirectResponse
    {
        $fields = $request->validate([
            'app_name' => 'nullable|string|max:32',
            'airline_name' => 'nullable|string|max:48',
            'emblem_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'logo' => 'nullable|image|mimes:png,jpeg,webp|max:64|dimensions:max_width=512,max_height=512',
            'remove_logo' => 'nullable|boolean',
        ]);
        $settings = array_filter($request->only('app_name', 'airline_name', 'emblem_color'), fn ($value) => $value !== null && $value !== '');
        $logo = $fields['logo'] ?? null;
        if ($logo) {
            $settings['logo'] = 'data:'.$logo->getMimeType().';base64,'.base64_encode($logo->get());
        } elseif (!$request->boolean('remove_logo')) {
            $savedLogo = $branding->read()['logo'] ?? null;
            if ($savedLogo !== null) {
                $settings['logo'] = $savedLogo;
            }
        }
        $branding->save($settings);

        return redirect()->route('jetsgoacars.admin.index')->with('status', 'Branding saved. Compatible ACARS clients apply it on their next connection.');
    }

    public function install(): RedirectResponse
    {
        try {
            Artisan::call('migrate', [
                '--path' => 'modules/OpenSimAcarsServer/Database/Migrations',
                '--force' => true,
            ]);
            Artisan::call('optimize:clear');
        } catch (\Throwable $e) {
            return redirect()
                ->route('jetsgoacars.admin.index')
                ->withErrors(['install' => 'Migration failed: '.$e->getMessage()]);
        }

        if (Schema::hasTable('jgo_acars_rules') && AcarsRule::query()->count() === 0) {
            return $this->seedDefaults();
        }

        return redirect()
            ->route('jetsgoacars.admin.index')
            ->with('status', 'OpenSim ACARS tables created and caches cleared.');
    }

    public function seedDefaults(): RedirectResponse
    {
        $count = $this->ruleService->seedMissing();
        Log::info('ACARS rule library added', ['actor'=>auth()->id(),'created'=>$count]);
        return redirect()->route('jetsgoacars.admin.index')->with('status', "$count missing rules added, all disabled. Existing rules were preserved.");
    }

    public function exportRules()
    {
        return response()->json([
            'exported_at'=>now()->toIso8601String(),
            'manifest'=>$this->ruleService->getRuleManifest(),
            'rules'=>AcarsRule::orderBy('sort_order')->orderBy('id')->get(),
        ])->header('Cache-Control', 'private, no-store')->header('Content-Disposition', 'attachment; filename="acars-rules.json"');
    }

    public function reconcileBriefings(): RedirectResponse
    {
        $count = app(\Modules\OpenSimAcarsServer\Services\AcarsBriefingService::class)->reconcile(auth()->id());
        return redirect()->route('jetsgoacars.admin.index')->with('status', "$count completed-flight briefing allocations linked to their reports. No flight, booking, points or financial records changed.");
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $request->validate(['rule_id'=>'nullable|integer|min:1','revision'=>'nullable|string|size:64']);
        $this->ruleService->save($request->all(), $request->filled('rule_id') ? (int) $request->input('rule_id') : null, $request->input('revision'), $request->user()->id);
        return redirect()->route('jetsgoacars.admin.index')->with('status', 'Rule saved. New flights receive the updated policy.');
    }

    public function toggleRule(Request $request, AcarsRule $rule): RedirectResponse
    {
        $request->validate(['revision'=>'required|string|size:64']);
        DB::transaction(function () use ($request, $rule) {
            $fresh = AcarsRule::lockForUpdate()->findOrFail($rule->id);
            $this->ruleService->assertRevision($fresh, $request->input('revision'));
            if (!$fresh->enabled) {
                $this->ruleService->validated(array_merge($fresh->toArray(), ['enabled'=>true,'condition_json'=>json_encode($fresh->condition)]));
            }
            $fresh->enabled = !$fresh->enabled;
            $fresh->save();
            Log::info('ACARS rule toggled', ['actor'=>$request->user()->id,'rule'=>$fresh->rule_key,'enabled'=>$fresh->enabled]);
        });
        return redirect()->route('jetsgoacars.admin.index')->with('status', 'Rule status updated.');
    }

    public function deleteRule(Request $request, AcarsRule $rule): RedirectResponse
    {
        $request->validate(['revision'=>'required|string|size:64']);
        DB::transaction(function () use ($request, $rule) {
            $fresh = AcarsRule::lockForUpdate()->findOrFail($rule->id);
            $this->ruleService->assertRevision($fresh, $request->input('revision'));
            Log::info('ACARS rule deleted', ['actor'=>$request->user()->id,'before'=>$fresh->getAttributes()]);
            $fresh->delete();
        });
        return redirect()->route('jetsgoacars.admin.index')->with('status', 'Rule removed.');
    }

    public function saveDiscord(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'nullable|boolean',
            'mode' => 'required|in:live_board,event_feed,both',
            'live_board_channel_id' => 'nullable|string|max:64',
            'event_feed_channel_id' => 'nullable|string|max:64',
        ]);

        $this->discordService->saveSettings([
            'enabled' => $request->boolean('enabled'),
            'mode' => $validated['mode'],
            'live_board_channel_id' => $validated['live_board_channel_id'] ?? '',
            'event_feed_channel_id' => $validated['event_feed_channel_id'] ?? '',
        ]);

        return redirect()->route('jetsgoacars.admin.index')->with('status', 'Discord bot settings saved.');
    }
}
