<?php

namespace App\Http\Controllers\Api\V1\Results;

use App\Http\Controllers\Api\V1\BaseApiController;
use App\Models\Election;
use App\Models\Elector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;

/**
 * Autorise un canal privé de scores live.
 *
 * Deux preuves d'accès sont acceptées : la session Laravel d'un utilisateur
 * inscrit au scrutin, ou le session_token émis après la validation OTP. Le
 * token OTP ne peut autoriser que le canal de sa propre élection.
 */
class LiveResultsChannelController extends BaseApiController
{
    public function authenticate(Request $request)
    {
        $data = $request->validate([
            'socket_id' => ['required', 'string'],
            'channel_name' => ['required', 'string'],
            'session_token' => ['nullable', 'string', 'size:64'],
        ]);

        if (! preg_match('/^private-election\.([0-9a-f-]{36})\.live$/i', $data['channel_name'], $matches)) {
            abort(403);
        }

        $election = Election::where('uuid', $matches[1])->firstOrFail();

        if (! $election->real_time_results || $election->status->value !== 'ongoing' || $election->public_results) {
            abort(403);
        }

        $user = $request->user();
        $userCanView = $user && $user->can('viewLiveResults', $election);

        if (! $userCanView && ! $this->hasValidVoterSession($data['session_token'] ?? null, $election)) {
            abort(403);
        }

        // Reverb utilise le protocole Pusher : le broadcaster signe la paire
        // socket_id / channel_name une fois l'autorisation métier validée.
        return Broadcast::connection()->validAuthenticationResponse($request, true);
    }

    private function hasValidVoterSession(?string $sessionToken, Election $election): bool
    {
        if (! $sessionToken) {
            return false;
        }

        $session = Cache::get("voter_session_{$sessionToken}");

        if (! $session || (int) ($session['election_id'] ?? 0) !== $election->id) {
            return false;
        }

        return Elector::query()
            ->whereKey($session['elector_id'] ?? 0)
            ->where('election_id', $election->id)
            ->where('status', 'active')
            ->exists();
    }
}
