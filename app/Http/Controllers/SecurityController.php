<?php

namespace App\Http\Controllers;

use App\Models\LoginSession;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Login & security: authenticator 2FA and the signed-in devices list. */
class SecurityController extends Controller
{
    private const PAGE = '/my-account/settings#security';

    public function twoFactorStart(Request $request)
    {
        $request->session()->put('2fa_pending', Totp::newSecret());

        return redirect(self::PAGE);
    }

    public function twoFactorConfirm(Request $request)
    {
        $secret = $request->session()->get('2fa_pending');
        if (! $secret || ! Totp::verify($secret, (string) $request->input('app_code'))) {
            return redirect(self::PAGE)->withErrors(['app_code' => 'That code is not right. Scan the QR code again and type the newest code.']);
        }

        $codes = $request->user()->enableTwoFactor($secret);
        $request->session()->forget('2fa_pending');

        return redirect(self::PAGE)->with('success', 'Two-step verification is on.')->with('2fa_backup', $codes);
    }

    public function twoFactorDisable(Request $request)
    {
        $user = $request->user();
        if (! $user->passesTwoFactor((string) $request->input('app_code'))) {
            return redirect(self::PAGE)->withErrors(['app_code' => 'That code is not right.']);
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null])->save();

        return redirect(self::PAGE)->with('success', 'Two-step verification is off.');
    }

    public function end(Request $request, LoginSession $session)
    {
        abort_unless($session->user_id === $request->user()->id, 404);
        if ($session->session_hash === LoginSession::hashOf($request)) {
            return redirect(self::PAGE)->withErrors(['session' => 'To sign out of this device, use Sign out.']);
        }

        $this->endWhere($request, LoginSession::whereKey($session->id));

        return redirect(self::PAGE)->with('success', 'That device was signed out.');
    }

    public function endOthers(Request $request)
    {
        $this->endWhere($request, LoginSession::where('user_id', $request->user()->id)->where('session_hash', '!=', LoginSession::hashOf($request)));

        return redirect(self::PAGE)->with('success', 'All other devices were signed out.');
    }

    /** Ends the rows, and changes the remember-me token so a "keep me signed in" cookie cannot sign them back in. */
    private function endWhere(Request $request, $query): void
    {
        $query->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'remote']);
        $request->user()->forceFill(['remember_token' => Str::random(60)])->save();
    }
}
