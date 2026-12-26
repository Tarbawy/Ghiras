<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Push;
use App\Services\Settings;
use App\Support\Audit;
use App\Support\Ctx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    private const DEVICE_COOKIE = 'ghiras_family';

    public function home(Request $request): RedirectResponse
    {
        if (!DB::table('users')->where('system_role', 'admin')->exists()) {
            return redirect()->route('install');
        }
        if (Auth::check()) {
            return redirect(Ctx::home());
        }
        return redirect()->route($this->deviceCode($request) ? 'profiles' : 'login');
    }

    public function showLogin()
    {
        return view('auth.login', ['allowRegister' => Settings::registrationOpen()]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:' . mb_strtolower($data['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput()->with('danger', 'Terlalu banyak cubaan. Cuba lagi dalam ' . ceil(RateLimiter::availableIn($key) / 60) . ' minit.');
        }
        $user = User::where('email', mb_strtolower($data['email']))->where('is_active', true)->first();
        if (!$user || !$user->password || !Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 900);
            return back()->withInput()->with('danger', 'E-mel atau kata laluan tidak sah.');
        }
        RateLimiter::clear($key);
        $m = FamilyService::parentFamilyOf($user->id);
        if (!$m && !$user->isAdmin()) {
            return back()->withInput()->with('danger', 'Akaun ini tidak dikaitkan dengan mana-mana keluarga yang aktif.');
        }
        return $this->signIn($request, $user, $m, $m ? 'parent' : null, $request->boolean('remember'));
    }

    public function showChildLogin(Request $request)
    {
        return view('auth.child-login', ['code' => $this->deviceCode($request)]);
    }

    public function childLogin(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|string|max:12', 'username' => 'required|string|max:40', 'pin' => 'required|digits_between:4,6']);
        $code = strtoupper(preg_replace('/\s+/', '', $data['code']));
        $username = mb_strtolower(trim($data['username']));
        $key = "child:$code:$username|" . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput()->with('danger', 'Terlalu banyak cubaan. Minta bantuan ayah atau ibu.');
        }
        $row = DB::table('users as u')
            ->join('family_members as fm', fn ($j) => $j->on('fm.user_id', '=', 'u.id')->where('fm.role', 'child'))
            ->join('families as f', fn ($j) => $j->on('f.id', '=', 'fm.family_id')->where('f.is_active', true))
            ->where('f.code', $code)->where('u.username', $username)->where('u.is_active', true)
            ->select('u.id', 'f.id as fid')->first();
        $user = $row ? User::find($row->id) : null;
        if (!$user || !$user->pin_hash || !Hash::check($data['pin'], $user->pin_hash)) {
            RateLimiter::hit($key, 900);
            return back()->withInput($request->except('pin'))->with('danger', 'Kod keluarga, nama pengguna atau PIN tidak tepat.');
        }
        RateLimiter::clear($key);
        return $this->signIn($request, $user, (int) $row->fid, 'child', true);
    }

    /** Skrin pilih profil pada peranti keluarga (tablet/telefon dikongsi). */
    public function profiles(Request $request)
    {
        $code = $this->deviceCode($request);
        $family = $code ? DB::table('families')->where('code', $code)->where('is_active', true)->first() : null;
        if (!$family) {
            return redirect()->route('login');
        }
        return view('auth.profiles', [
            'family' => $family,
            'parents' => FamilyService::parents((int) $family->id),
            'children' => array_values(array_filter(FamilyService::children((int) $family->id), fn ($c) => $c['is_active'])),
        ]);
    }

    public function profileLogin(Request $request): RedirectResponse
    {
        $code = $this->deviceCode($request);
        $family = $code ? DB::table('families')->where('code', $code)->where('is_active', true)->first() : null;
        if (!$family) {
            return redirect()->route('login');
        }
        $data = $request->validate(['user_id' => 'required|integer', 'secret' => 'required|string|max:200']);
        $key = "profile:{$family->id}:{$data['user_id']}|" . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->with('danger', 'Terlalu banyak cubaan. Cuba lagi selepas 15 minit.');
        }
        $member = DB::table('family_members')->where('family_id', $family->id)->where('user_id', $data['user_id'])->first();
        $user = $member ? User::where('id', $member->user_id)->where('is_active', true)->first() : null;
        $ok = $user && (
            ($user->pin_hash && Hash::check($data['secret'], $user->pin_hash))
            || ($member->role === 'parent' && $user->password && Hash::check($data['secret'], $user->password))
        );
        if (!$ok) {
            RateLimiter::hit($key, 900);
            return back()->with('danger', 'PIN atau kata laluan tidak tepat.')->with('pick', $data['user_id']);
        }
        RateLimiter::clear($key);
        return $this->signIn($request, $user, (int) $family->id, $member->role, true);
    }

    // ----- App Ghiras Anak (PWA khas anak, skop /anak/) -----

    /** Skrin masuk app anak: pilih profil anak + PIN. ?kod=XXXX menyimpan kod keluarga pada peranti. */
    public function kidsEntry(Request $request)
    {
        if (Ctx::isChild()) {
            return redirect()->route('child.home');
        }
        if ($request->filled('kod')) {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->query('kod')));
            if (DB::table('families')->where('code', $code)->where('is_active', true)->exists()) {
                return redirect()->route('kids.entry')
                    ->withCookie(Cookie::make(self::DEVICE_COOKIE, $code, 60 * 24 * 365, null, null, null, true, false, 'Lax'));
            }
            return redirect()->route('kids.entry')->with('danger', 'Kod keluarga tidak dijumpai.');
        }
        $code = $this->deviceCode($request);
        $family = $code ? DB::table('families')->where('code', $code)->where('is_active', true)->first() : null;
        return view('kids.entry', [
            'family' => $family,
            'children' => $family ? array_values(array_filter(FamilyService::children((int) $family->id), fn ($c) => $c['is_active'])) : [],
        ]);
    }

    /** Simpan kod keluarga pada peranti anak (sekali sahaja). */
    public function kidsCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|string|max:12'], [], ['code' => 'kod keluarga']);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['code']));
        $key = 'kidscode|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->with('danger', 'Terlalu banyak cubaan. Minta bantuan ayah atau ibu.');
        }
        if (!DB::table('families')->where('code', $code)->where('is_active', true)->exists()) {
            RateLimiter::hit($key, 900);
            return back()->withInput()->with('danger', 'Kod keluarga tidak dijumpai. Semak semula dengan ayah atau ibu.');
        }
        return redirect()->route('kids.entry')
            ->withCookie(Cookie::make(self::DEVICE_COOKIE, $code, 60 * 24 * 365, null, null, null, true, false, 'Lax'));
    }

    /** Log masuk anak dengan PIN dalam app anak (anak sahaja, bukan ibu bapa). */
    public function kidsLogin(Request $request): RedirectResponse
    {
        $code = $this->deviceCode($request);
        $family = $code ? DB::table('families')->where('code', $code)->where('is_active', true)->first() : null;
        if (!$family) {
            return redirect()->route('kids.entry');
        }
        $data = $request->validate(['user_id' => 'required|integer', 'secret' => 'required|digits_between:4,6']);
        $key = "profile:{$family->id}:{$data['user_id']}|" . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->with('danger', 'Terlalu banyak cubaan. Cuba lagi selepas 15 minit, atau minta bantuan ayah atau ibu.');
        }
        $member = DB::table('family_members')->where('family_id', $family->id)->where('user_id', $data['user_id'])->where('role', 'child')->first();
        $user = $member ? User::where('id', $member->user_id)->where('is_active', true)->first() : null;
        if (!$user || !$user->pin_hash || !Hash::check($data['secret'], $user->pin_hash)) {
            RateLimiter::hit($key, 900);
            return back()->with('danger', 'PIN tidak tepat. Cuba lagi ya!')->with('pick', $data['user_id']);
        }
        RateLimiter::clear($key);
        return $this->signIn($request, $user, (int) $family->id, 'child', true);
    }

    public function switchProfile(Request $request): RedirectResponse
    {
        $wasChild = Ctx::isChild();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($wasChild) {
            return redirect()->route('kids.entry');
        }
        return redirect()->route($this->deviceCode($request) ? 'profiles' : 'login');
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::log('logout');
        // Log keluar menghentikan notifikasi pengguna ini pada peranti ini (tukar profil tidak)
        if (Auth::id() && is_string($request->input('peranti'))) {
            Push::unsubscribe((int) Auth::id(), $request->input('peranti'));
        }
        $wasChild = Ctx::isChild();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $r = redirect()->route($wasChild && !$request->boolean('forget') ? 'kids.entry' : 'login')->with('success', 'Anda telah log keluar. Jumpa lagi!');
        if ($request->boolean('forget')) {
            $r->withoutCookie(self::DEVICE_COOKIE);
        }
        return $r;
    }

    public function showRegister()
    {
        if (!Settings::registrationOpen()) {
            return redirect()->route('login')->with('warning', 'Pendaftaran keluarga baharu ditutup buat masa ini.');
        }
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        abort_if(!Settings::registrationOpen(), 403);
        $data = $request->validate([
            'family' => 'required|string|min:2|max:120',
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'relation' => ['required', Rule::in(['ayah', 'ibu', 'penjaga'])],
            'password' => 'required|string|min:8|confirmed',
        ], [], ['family' => 'nama keluarga', 'name' => 'nama', 'relation' => 'hubungan', 'password' => 'kata laluan', 'email' => 'e-mel']);

        $r = FamilyService::create($data['family'], $data['name'], $data['email'], $data['password'], $data['relation']);
        $user = User::find($r['user_id']);
        $resp = $this->signIn($request, $user, $r['family_id'], 'parent', true, route('parent.children.create'));
        Audit::log('family.create', 'family', $r['family_id']);
        return $resp->with('success', 'Ahlan wa sahlan! Keluarga anda telah didaftarkan. Langkah seterusnya: tambah profil anak.');
    }

    // ---------------------------------------------------------------

    private function signIn(Request $request, User $user, ?int $familyId, ?string $role, bool $remember = false, ?string $to = null): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        session()->forget('view_child');
        session(['fid' => $familyId, 'role' => $role]);
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::log('login', 'user', $user->id, ['role' => $role]);

        $resp = redirect($to ?? Ctx::home());
        if ($familyId) {
            $code = DB::table('families')->where('id', $familyId)->value('code');
            $resp->withCookie(Cookie::make(self::DEVICE_COOKIE, $code, 60 * 24 * 365, null, null, null, true, false, 'Lax'));
        }
        return $resp;
    }

    private function deviceCode(Request $request): ?string
    {
        $c = $request->cookie(self::DEVICE_COOKIE);
        return is_string($c) && preg_match('/^[A-Z0-9]{4,12}$/', $c) ? $c : null;
    }
}
