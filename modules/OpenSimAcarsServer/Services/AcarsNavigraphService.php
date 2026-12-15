<?php

namespace Modules\OpenSimAcarsServer\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AcarsNavigraphService
{
    private const AUTH_URL = 'https://identity.api.navigraph.com/connect/authorize';
    private const TOKEN_URL = 'https://identity.api.navigraph.com/connect/token';

    public function isConfigured(): bool
    {
        return !empty(env('NAVIGRAPH_CLIENT_ID')) && !empty(env('NAVIGRAPH_CLIENT_SECRET'));
    }

    public function isLinked(User $user): bool
    {
        if (!Schema::hasTable('jgo_acars_navigraph_tokens')) {
            return false;
        }

        return DB::table('jgo_acars_navigraph_tokens')
            ->where('user_id', $user->id)
            ->exists();
    }

    public function buildAuthorizeUrl(string $state, string $codeChallenge): string
    {
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => (string) env('NAVIGRAPH_CLIENT_ID', ''),
            'redirect_uri' => url('/acars/navigraph/callback'),
            'scope' => 'openid charts fmsdata offline_access',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);

        return self::AUTH_URL.'?'.$query;
    }

    public function exchangeCode(User $user, string $code, string $codeVerifier): bool
    {
        if (!$this->isConfigured() || !Schema::hasTable('jgo_acars_navigraph_tokens')) {
            return false;
        }

        $resp = Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'client_id' => (string) env('NAVIGRAPH_CLIENT_ID'),
            'client_secret' => (string) env('NAVIGRAPH_CLIENT_SECRET'),
            'redirect_uri' => url('/acars/navigraph/callback'),
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]);

        if (!$resp->successful()) {
            return false;
        }

        $json = $resp->json();
        $access = (string) ($json['access_token'] ?? '');
        if ($access === '') {
            return false;
        }

        $refresh = isset($json['refresh_token']) ? (string) $json['refresh_token'] : null;
        $expiresIn = (int) ($json['expires_in'] ?? 3600);
        $now = Carbon::now('UTC');

        DB::table('jgo_acars_navigraph_tokens')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'access_token' => Crypt::encryptString($access),
                'refresh_token' => $refresh ? Crypt::encryptString($refresh) : null,
                'scope' => (string) ($json['scope'] ?? ''),
                'expires_at' => $now->copy()->addSeconds($expiresIn),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        return true;
    }

    public function disconnect(User $user): void
    {
        if (!Schema::hasTable('jgo_acars_navigraph_tokens')) {
            return;
        }

        DB::table('jgo_acars_navigraph_tokens')
            ->where('user_id', $user->id)
            ->delete();
    }
}
