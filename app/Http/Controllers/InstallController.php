<?php

namespace App\Http\Controllers;

use App\Services\FamilyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Pemasangan kali pertama melalui pelayar: jalankan migrasi, data asas dan cipta akaun pentadbir.
 * Hanya tersedia selagi tiada pentadbir wujud. Jika INSTALL_TOKEN ditetapkan dalam .env, token itu diperlukan.
 */
class InstallController extends Controller
{
    private function installed(): bool
    {
        try {
            return Schema::hasTable('users') && DB::table('users')->where('system_role', 'admin')->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public function show()
    {
        if ($this->installed()) {
            return redirect()->route('login');
        }
        $checks = [
            'PHP ' . PHP_VERSION . ' (≥ 8.3)' => version_compare(PHP_VERSION, '8.3.0', '>='),
            'Sambungan pdo_mysql' => extension_loaded('pdo_mysql'),
            'Sambungan mbstring' => extension_loaded('mbstring'),
            'Sambungan intl' => extension_loaded('intl'),
            'APP_KEY ditetapkan' => !empty(config('app.key')),
            'Folder storage boleh ditulis' => is_writable(storage_path()),
            'Folder bootstrap/cache boleh ditulis' => is_writable(base_path('bootstrap/cache')),
        ];
        try {
            DB::connection()->getPdo();
            $checks['Sambungan pangkalan data'] = true;
        } catch (\Throwable) {
            $checks['Sambungan pangkalan data (semak tetapan DB_ dalam .env)'] = false;
        }
        return view('install', ['checks' => $checks, 'needToken' => (bool) env('INSTALL_TOKEN')]);
    }

    public function store(Request $request)
    {
        abort_if($this->installed(), 403);
        if ($t = env('INSTALL_TOKEN')) {
            abort_unless(hash_equals((string) $t, (string) $request->input('token')), 403, 'Token pemasangan tidak sah.');
        }
        $d = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8|confirmed',
            'family' => 'nullable|string|max:120',
            'relation' => ['nullable', Rule::in(['ayah', 'ibu', 'penjaga'])],
        ], [], ['name' => 'nama', 'email' => 'e-mel', 'password' => 'kata laluan']);

        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--force' => true]);

        $fid = null;
        if (!empty($d['family'])) {
            $r = FamilyService::create($d['family'], $d['name'], $d['email'], $d['password'], $d['relation'] ?? 'ayah');
            $uid = $r['user_id'];
            $fid = $r['family_id'];
        } else {
            $uid = \App\Support\Sql::insert('users', ['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => Hash::make($d['password'])]);
        }
        \App\Support\Sql::update('users', ['system_role' => 'admin'], 'id = :id', ['id' => $uid]);

        Auth::loginUsingId($uid);
        $request->session()->regenerate();
        session(['fid' => $fid, 'role' => $fid ? 'parent' : null]);
        return redirect($fid ? route('parent.children.create') : route('admin.home'))
            ->with('success', 'Alhamdulillah, Ghiras berjaya dipasang!');
    }
}
