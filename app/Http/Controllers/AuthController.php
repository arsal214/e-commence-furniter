<?php

namespace App\Http\Controllers;

use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        if (Auth::check()) {
            return redirect(Auth::user()->homeUrl());
        }
        // Store intended redirect from query param (e.g. ?redirect=/checkout)
        if ($request->query('redirect')) {
            session(['url.intended' => $request->query('redirect')]);
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ]);

        $user = $this->checkPassword($credentials);

        // Admins sign in at /admin/login only; here they get the same message as a wrong password.
        if (! $user || $user->isAdmin()) {
            return back()->withErrors(['email' => 'The provided credentials do not match our records.'])->onlyInput('email');
        }

        return $this->signIn($request, $user, $request->boolean('remember'));
    }

    /** Starts Google sign-in. The state value ties the callback to this browser. */
    public function google(Request $request)
    {
        abort_unless(config('services.google.client_id'), 404);
        $state = \Illuminate\Support\Str::random(40);
        $request->session()->put('google_state', $state);

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => config('services.google.client_id'), 'redirect_uri' => route('auth.google.callback'), 'response_type' => 'code',
            'scope' => 'openid email profile', 'state' => $state, 'prompt' => 'select_account',
        ]));
    }

    /**
     * Google sends the shopper back here. A known Google account signs in; a verified Google email that matches an
     * account links to it; otherwise a new account is made. 2FA and bans still apply through signIn().
     */
    public function googleCallback(Request $request)
    {
        abort_unless(config('services.google.client_id'), 404);
        $state = $request->session()->pull('google_state');
        if (! $state || ! hash_equals($state, (string) $request->query('state')) || ! $request->query('code')) {
            return redirect()->route('login')->withErrors(['email' => 'Google sign-in was cancelled or expired. Please try again.']);
        }
        try {
            $token = \Illuminate\Support\Facades\Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'code' => $request->query('code'), 'client_id' => config('services.google.client_id'), 'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => route('auth.google.callback'), 'grant_type' => 'authorization_code',
            ])->throw()->json('access_token');
            $g = \Illuminate\Support\Facades\Http::withToken($token)->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Google sign-in failed: ' . $e->getMessage());

            return redirect()->route('login')->withErrors(['email' => 'We could not reach Google. Please try again or use your email and password.']);
        }
        if (empty($g['sub']) || empty($g['email']) || empty($g['email_verified'])) {
            return redirect()->route('login')->withErrors(['email' => 'Your Google account has no verified email address.']);
        }

        $user = User::where('google_id', $g['sub'])->first() ?? User::where('email', $g['email'])->first();
        if ($user?->isAdmin()) {
            return redirect()->route('login')->withErrors(['email' => 'Admins sign in at the admin login.']);
        }
        if ($user) {
            $user->google_id ?: $user->forceFill(['google_id' => $g['sub'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        } else {
            $user = User::forceCreate(['name' => mb_substr($g['name'] ?? strtok($g['email'], '@'), 0, 255), 'email' => $g['email'], 'role' => 'customer',
                'password' => \Illuminate\Support\Str::random(40), 'google_id' => $g['sub'], 'email_verified_at' => now()]);
        }

        return $this->signIn($request, $user, true);
    }

    /** The user whose email and password match, without signing them in. */
    private function checkPassword(array $credentials): ?User
    {
        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        return $user && $provider->validateCredentials($user, $credentials) ? $user : null;
    }

    /** Signs in after the password, or first asks for the authenticator code when 2FA is on. */
    private function signIn(Request $request, User $user, bool $remember, bool $codeChecked = false)
    {
        if ($user->banned_at) {
            return redirect()->route('login')->withErrors(['email' => 'This account is closed. Contact info@peytonghalib.com if you think this is a mistake.'])->onlyInput('email');
        }
        if ($user->two_factor_secret && ! $codeChecked) {
            $request->session()->put('login_2fa', ['id' => $user->id, 'remember' => $remember, 'until' => now()->addMinutes(5)->timestamp, 'tries' => 0]);

            return redirect()->route('login.2fa');
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $this->alertIfNewDevice($request, $user);

        if ($user->isAdmin()) {
            return redirect()->intended('/admin');
        }
        // Flow B: accounts created at guest checkout must set their own password
        // before anything else on their first sign-in.
        if ($user->must_reset_password) {
            return redirect()->route('account.set-password');
        }

        // A store owner always starts at the dashboard; shoppers go back to where they were headed.
        return $user->isSeller() ? redirect('/seller') : redirect()->intended($user->homeUrl());
    }

    /**
     * Emails the user when they sign in from a browser/device they have not used before.
     * Skipped for an account with no sign-in history yet (history starts when this shipped), so nobody is mailed for no reason.
     */
    private function alertIfNewDevice(Request $request, User $user): void
    {
        $ua = \Illuminate\Support\Str::limit((string) $request->userAgent(), 250, '');
        $seen = \App\Models\LoginSession::where('user_id', $user->id);
        if (! (clone $seen)->exists() || $seen->where('user_agent', $ua)->exists()) {
            return;
        }

        $ip = $request->ip();
        $when = now()->format('M j, Y g:i A') . ' (' . config('app.timezone') . ')';
        // After the response, so a slow location lookup or mail server never delays signing in.
        dispatch(function () use ($user, $ua, $ip, $when) {
            $device = (new \App\Models\LoginSession(['user_agent' => $ua]))->device();
            $where = trim((app(\App\Services\GeoIp::class)->place($ip) ?? 'Unknown location') . ' · ' . $ip, ' ·');
            try {
                Mail::to($user->email)->send(new \App\Mail\NewSignInMail($user, $device, $where, $when));
            } catch (\Throwable $e) {
                \App\Models\EmailLog::recordFailure($user->email, \App\Mail\NewSignInMail::class, $e->getMessage(), $user->id);
            }
        })->afterResponse();
    }

    public function showTwoFactor(Request $request)
    {
        if (! $request->session()->has('login_2fa')) {
            return redirect()->route('login');
        }

        return view('auth.login-2fa');
    }

    public function twoFactor(Request $request)
    {
        $pending = $request->session()->get('login_2fa');
        $user = $pending && $pending['until'] > time() ? User::find($pending['id']) : null;
        if (! $user || ! $user->two_factor_secret) {
            $request->session()->forget('login_2fa');

            return redirect()->route('login')->withErrors(['email' => 'That took too long. Please sign in again.']);
        }

        if (! $user->passesTwoFactor((string) $request->input('code'))) {
            if (++$pending['tries'] >= 5) {
                $request->session()->forget('login_2fa');

                return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Please sign in again.']);
            }
            $request->session()->put('login_2fa', $pending);

            return back()->withErrors(['code' => 'That code is not right. Use the newest code from your app, or a backup code.']);
        }

        $request->session()->forget('login_2fa');

        return $this->signIn($request, $user, $pending['remember'], codeChecked: true);
    }

    public function showAdminLogin()
    {
        if (Auth::check() && Auth::user()->isAdmin()) {
            return redirect('/admin');
        }

        return view('auth.admin-login');
    }

    public function adminLogin(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);

        $user = $this->checkPassword($credentials);
        if ($user && $user->isAdmin()) {
            return $this->signIn($request, $user, false);
        }

        return back()->withErrors(['email' => 'The provided credentials do not match our records.'])->onlyInput('email');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return redirect('/my-account');
        }
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'email', 'unique:users,email'],
            'password'              => ['required', 'min:8'],
        ]);

        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'role'     => 'customer',
            'password' => Hash::make($data['password']),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        try {
            Mail::to($user->email)->send(new WelcomeMail($user));
        } catch (\Exception $e) {
            \Log::warning('Welcome email failed: ' . $e->getMessage());
            \App\Models\EmailLog::recordFailure($user->email, WelcomeMail::class, $e->getMessage(), $user->id);
        }

        return redirect('/my-account');
    }

    public function logout(Request $request)
    {
        \App\Models\LoginSession::where('session_hash', \App\Models\LoginSession::hashOf($request))->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => 'signed_out']);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login');
    }

    // ──────────────────────────────────────────────
    //  First-login password setup (guest-checkout accounts, flow B)
    // ──────────────────────────────────────────────

    /** Show the "choose your own password" screen. */
    public function showSetPassword()
    {
        return view('auth.set-password');
    }

    /** Persist the chosen password and clear the forced-reset flag. */
    public function setPassword(Request $request)
    {
        $request->validate([
            'password' => ['required', 'min:8', 'confirmed'],
        ]);

        $request->user()->forceFill([
            'password'            => Hash::make($request->password),
            'must_reset_password' => false,
        ])->save();

        return redirect('/my-account')->with('status', 'Your password is set — welcome to PeytonGhalib!');
    }

    // ──────────────────────────────────────────────
    //  Password reset
    // ──────────────────────────────────────────────

    /** Email the password reset link. */
    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)])->onlyInput('email');
    }

    /** Show the reset password form (from the emailed link). */
    public function showResetForm(Request $request, string $token)
    {
        return view('auth.reset', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    /** Persist the new password. */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'    => ['required'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($request) {
                $user->forceFill([
                    'password'       => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
                // A reset means the old password may be known: end every signed-in device.
                \App\Models\LoginSession::where('user_id', $user->id)->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'remote']);
                \App\Mail\PasswordChangedMail::notify($request, $user);
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect('/login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)])->onlyInput('email');
    }
}
