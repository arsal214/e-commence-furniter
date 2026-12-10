<?php

namespace App\Mail;

use App\Models\EmailLog;
use App\Models\LoginSession;
use App\Models\User;
use App\Services\GeoIp;
use Illuminate\Bus\Queueable;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/** Tells the owner their password changed, so a stranger changing it does not go unnoticed. */
class PasswordChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public string $device, public string $where, public string $when) {}

    /** Sends after the response, so a slow location lookup or mail server never delays the page. */
    public static function notify(Request $request, User $user, ?string $to = null): void
    {
        $to ??= $user->email;
        $ua = (string) $request->userAgent();
        $ip = $request->ip();
        $when = now()->format('M j, Y g:i A') . ' (' . config('app.timezone') . ')';
        $class = static::class; // read here: inside the dispatched closure static:: is this base class

        dispatch(function () use ($class, $user, $to, $ua, $ip, $when) {
            $device = (new LoginSession(['user_agent' => $ua]))->device();
            $where = trim((app(GeoIp::class)->place($ip) ?? 'Unknown location') . ' · ' . $ip, ' ·');
            try {
                Mail::to($to)->send(new $class($user, $device, $where, $when));
            } catch (\Throwable $e) {
                EmailLog::recordFailure($to, $class, $e->getMessage(), $user->id);
            }
        })->afterResponse();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Peyton Ghalib password was changed');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-changed');
    }
}
