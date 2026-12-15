<?php

namespace Modules\OpenSimAcarsServer\Services;

use App\Models\Enums\PirepSource;
use App\Models\Enums\PirepState;
use App\Models\Pirep;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AcarsDiscordService
{
    private const DISCORD_API = 'https://discord.com/api/v10';

    public function getSettings(): array
    {
        $defaults = [
            'enabled' => (bool) config('jetsgoacars.discord.enabled', false),
            'mode' => (string) config('jetsgoacars.discord.mode', 'both'),
            'live_board_channel_id' => (string) (config('jetsgoacars.discord.live_board_channel_id') ?? ''),
            'event_feed_channel_id' => (string) (config('jetsgoacars.discord.event_feed_channel_id') ?? ''),
            'has_bot_token' => !empty(env('JGO_ACARS_DISCORD_BOT_TOKEN')),
        ];

        if (!Schema::hasTable('jgo_acars_discord_state')) {
            return $defaults;
        }

        $row = DB::table('jgo_acars_discord_state')->where('channel_id', '__settings__')->first();
        if (!$row || empty($row->payload_hash)) {
            return $defaults;
        }

        $saved = json_decode($row->payload_hash, true);
        if (!is_array($saved)) {
            return $defaults;
        }

        return array_merge($defaults, [
            'enabled' => (bool) ($saved['enabled'] ?? $defaults['enabled']),
            'mode' => (string) ($saved['mode'] ?? $defaults['mode']),
            'live_board_channel_id' => (string) ($saved['live_board_channel_id'] ?? $defaults['live_board_channel_id']),
            'event_feed_channel_id' => (string) ($saved['event_feed_channel_id'] ?? $defaults['event_feed_channel_id']),
        ]);
    }

    public function saveSettings(array $input): void
    {
        if (!Schema::hasTable('jgo_acars_discord_state')) {
            return;
        }

        $now = Carbon::now('UTC');
        $payload = json_encode([
            'enabled' => (bool) ($input['enabled'] ?? false),
            'mode' => in_array($input['mode'] ?? 'both', ['live_board', 'event_feed', 'both'], true)
                ? $input['mode']
                : 'both',
            'live_board_channel_id' => trim((string) ($input['live_board_channel_id'] ?? '')),
            'event_feed_channel_id' => trim((string) ($input['event_feed_channel_id'] ?? '')),
        ]);

        DB::table('jgo_acars_discord_state')->updateOrInsert(
            ['channel_id' => '__settings__'],
            [
                'mode' => 'settings',
                'payload_hash' => $payload,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function onFlightStarted(Pirep $pirep): void
    {
        $settings = $this->getSettings();
        if (!$settings['enabled']) {
            return;
        }

        if (in_array($settings['mode'], ['event_feed', 'both'], true)) {
            $this->postEventEmbed($settings['event_feed_channel_id'], [
                'title' => sprintf('%s Departing %s → %s', $pirep->flight_number, $pirep->dpt_airport_id, $pirep->arr_airport_id),
                'description' => sprintf('Pilot **%s** started flight tracking via JGO ACARS.', $pirep->user->name ?? 'Pilot'),
                'color' => 0x230C93,
                'timestamp' => Carbon::now('UTC')->toIso8601String(),
            ]);
        }

        if (in_array($settings['mode'], ['live_board', 'both'], true)) {
            $this->refreshLiveBoard($settings['live_board_channel_id']);
        }
    }

    public function onFlightUpdated(Pirep $pirep): void
    {
        $settings = $this->getSettings();
        if (!$settings['enabled']) {
            return;
        }

        if (in_array($settings['mode'], ['live_board', 'both'], true)) {
            $this->refreshLiveBoard($settings['live_board_channel_id']);
        }
    }

    public function onFlightFinished(Pirep $pirep, int $score): void
    {
        $settings = $this->getSettings();
        if (!$settings['enabled']) {
            return;
        }

        if (in_array($settings['mode'], ['event_feed', 'both'], true)) {
            $fpm = $pirep->landing_rate !== null ? sprintf('%d fpm', round((float) $pirep->landing_rate)) : 'N/A';
            $this->postEventEmbed($settings['event_feed_channel_id'], [
                'title' => sprintf('%s Arrived at %s', $pirep->flight_number, $pirep->arr_airport_id),
                'description' => sprintf(
                    'Pilot **%s** completed %s → %s · Landing **%s** · Score **%d/100**',
                    $pirep->user->name ?? 'Pilot',
                    $pirep->dpt_airport_id,
                    $pirep->arr_airport_id,
                    $fpm,
                    $score
                ),
                'url' => url('/pireps/'.$pirep->id),
                'color' => 0x84C959,
                'timestamp' => Carbon::now('UTC')->toIso8601String(),
            ]);
        }

        if (in_array($settings['mode'], ['live_board', 'both'], true)) {
            $this->refreshLiveBoard($settings['live_board_channel_id']);
        }
    }

    public function onFlightCancelled(Pirep $pirep): void
    {
        $settings = $this->getSettings();
        if (!$settings['enabled']) {
            return;
        }

        if (in_array($settings['mode'], ['live_board', 'both'], true)) {
            $this->refreshLiveBoard($settings['live_board_channel_id']);
        }
    }

    /**
     * Maintains a single persistent Discord message updated in place (no channel spam).
     */
    public function refreshLiveBoard(string $channelId): void
    {
        $token = (string) env('JGO_ACARS_DISCORD_BOT_TOKEN', '');
        if ($token === '' || $channelId === '' || !Schema::hasTable('jgo_acars_discord_state')) {
            return;
        }

        $active = Pirep::query()
            ->with(['user', 'position'])
            ->where('state', PirepState::IN_PROGRESS)
            ->where('source', PirepSource::ACARS)
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get();

        $lines = [];
        foreach ($active as $p) {
            $pos = $p->position;
            $alt = $pos ? sprintf('FL%03d', (int) round(((float) $pos->altitude) / 100)) : 'GND';
            $gs = $pos ? sprintf('%d kt', (int) $pos->gs) : '0 kt';
            $lines[] = sprintf(
                '**%s** · `%s → %s` · %s · %s · %s',
                $p->flight_number,
                $p->dpt_airport_id,
                $p->arr_airport_id,
                $p->user->name ?? 'Pilot',
                $alt,
                $gs
            );
        }

        $description = count($lines) > 0
            ? implode("\n", $lines)
            : '_No active ACARS flights right now. Book a flight on JGO to appear here._';

        $hash = hash('sha256', $description);
        $state = DB::table('jgo_acars_discord_state')->where('channel_id', $channelId)->first();

        if ($state && $state->payload_hash === $hash && !empty($state->message_id)) {
            return;
        }

        $body = [
            'embeds' => [[
                'title' => sprintf('JetsGo Portugal — Live Flight Board (%d active)', count($lines)),
                'description' => $description,
                'color' => 0xFFBF46,
                'footer' => ['text' => 'Auto-updated in place by JGO ACARS'],
                'timestamp' => Carbon::now('UTC')->toIso8601String(),
            ]],
        ];

        try {
            $http = Http::timeout(5)->withHeaders(['Authorization' => 'Bot '.$token]);

            if ($state && !empty($state->message_id)) {
                $resp = $http->patch(self::DISCORD_API."/channels/{$channelId}/messages/{$state->message_id}", $body);
                if ($resp->successful()) {
                    $this->saveBoardState($channelId, $state->message_id, $hash);
                    return;
                }
            }

            $resp = $http->post(self::DISCORD_API."/channels/{$channelId}/messages", $body);
            if ($resp->successful()) {
                $messageId = (string) ($resp->json('id') ?? '');
                if ($messageId !== '') {
                    $this->saveBoardState($channelId, $messageId, $hash);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('JGO ACARS Discord live board update failed: '.$e->getMessage());
        }
    }

    private function postEventEmbed(string $channelId, array $embed): void
    {
        $token = (string) env('JGO_ACARS_DISCORD_BOT_TOKEN', '');
        if ($token === '' || $channelId === '') {
            return;
        }

        try {
            Http::timeout(5)
                ->withHeaders(['Authorization' => 'Bot '.$token])
                ->post(self::DISCORD_API."/channels/{$channelId}/messages", [
                    'embeds' => [$embed],
                ]);
        } catch (\Throwable $e) {
            Log::warning('JGO ACARS Discord event post failed: '.$e->getMessage());
        }
    }

    private function saveBoardState(string $channelId, string $messageId, string $hash): void
    {
        $now = Carbon::now('UTC');
        DB::table('jgo_acars_discord_state')->updateOrInsert(
            ['channel_id' => $channelId],
            [
                'mode' => 'live_board',
                'message_id' => $messageId,
                'payload_hash' => $hash,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }
}
