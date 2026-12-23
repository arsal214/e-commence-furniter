<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Expo push notifications for the mobile app. Never throws: a failed push must not break an order. */
class PushService
{
    public function send(int $userId, string $title, string $body, array $data = []): void
    {
        try {
            $tokens = DB::table('push_tokens')->where('user_id', $userId)->pluck('token');
            if ($tokens->isEmpty()) {
                return;
            }
            $res = Http::timeout(5)->post('https://exp.host/--/api/v2/push/send',
                $tokens->map(fn ($t) => ['to' => $t, 'title' => $title, 'body' => $body, 'data' => $data, 'sound' => 'default'])->all())->json('data', []);
            // Drop tokens Expo says are dead (app uninstalled).
            foreach ($res as $i => $r) {
                if (($r['details']['error'] ?? null) === 'DeviceNotRegistered') {
                    DB::table('push_tokens')->where('token', $tokens[$i])->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Push to user {$userId} failed: " . $e->getMessage());
        }
    }
}
