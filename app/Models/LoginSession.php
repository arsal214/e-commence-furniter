<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LoginSession extends Model
{
    protected $fillable = ['user_id', 'session_hash', 'ip_address', 'user_agent', 'last_seen_at', 'ended_at', 'end_reason'];

    protected $casts = ['last_seen_at' => 'datetime', 'ended_at' => 'datetime'];

    public static function hashOf(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }

    /** Still signed in: not ended and used within the session lifetime. */
    public function isActive(): bool
    {
        return ! $this->ended_at && $this->last_seen_at->gt(now()->subMinutes((int) config('session.lifetime')));
    }

    /** "Chrome on Windows" from the browser's user agent. */
    public function device(): string
    {
        $ua = (string) $this->user_agent;
        $browser = collect(['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Chrome/' => 'Chrome', 'CriOS' => 'Chrome', 'Firefox/' => 'Firefox', 'FxiOS' => 'Firefox', 'Safari/' => 'Safari'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle), 'Browser');
        $os = collect(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle), 'unknown device');

        return "{$browser} on {$os}";
    }

    public static function start(Request $request, User $user): self
    {
        return static::firstOrCreate(['session_hash' => static::hashOf($request)], [
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'last_seen_at' => now(),
        ]);
    }
}
