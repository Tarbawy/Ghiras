<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Settings;
use App\Support\Audit;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        $s = [];
        foreach (array_keys(Settings::FAMILY_DEFAULTS) as $k) {
            $s[$k] = Settings::get($fid, $k);
        }
        return view('parent.settings', [
            'family' => Ctx::family(),
            'parents' => FamilyService::parents($fid),
            'domains' => FamilyService::domains($fid),
            's' => $s,
            'me' => auth()->user(),
        ]);
    }

    /** Tukar kod keluarga: kod pilihan sendiri atau jana kod rawak baharu. */
    public function code(Request $request)
    {
        $fid = Ctx::familyId();
        $old = (string) Sql::value('SELECT code FROM families WHERE id = ?', [$fid]);
        if ($request->input('action') === 'random') {
            $code = FamilyService::generateCode();
        } else {
            $request->merge(['code' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('code')))]);
            $code = $request->validate([
                'code' => ['required', 'string', 'regex:/^[A-Z0-9]{6,12}$/', Rule::unique('families', 'code')->ignore($fid)],
            ], [
                'code.regex' => 'Kod keluarga mesti 6 hingga 12 huruf atau nombor, tanpa ruang atau simbol.',
                'code.unique' => 'Kod keluarga ini sudah digunakan. Sila pilih kod lain.',
            ], ['code' => 'kod keluarga'])['code'];
            if ($code === $old) {
                return back()->with('info', 'Kod keluarga tidak berubah.');
            }
        }
        Sql::update('families', ['code' => $code], 'id = :id', ['id' => $fid]);
        Audit::log('settings.family_code', 'family', $fid, ['old' => $old, 'new' => $code]);
        // Peranti ini sendiri terus menggunakan kod baharu
        return back()->with('success', "Kod keluarga kini $code. Peranti anak yang menggunakan kod lama perlu memasukkan kod baharu sekali lagi.")
            ->withCookie(\Illuminate\Support\Facades\Cookie::make('ghiras_family', $code, 60 * 24 * 365, null, null, null, true, false, 'Lax'));
    }

    public function family(Request $request)
    {
        $fid = Ctx::familyId();
        $d = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'streak_threshold' => 'required|integer|min:50|max:100',
            'daily_bonus' => 'required|integer|min:0|max:500',
            'streak7_bonus' => 'required|integer|min:0|max:1000',
            'streak30_bonus' => 'required|integer|min:0|max:5000',
            'backfill_days' => 'required|integer|min:0|max:7',
        ]);
        Sql::update('families', ['name' => $d['name']], 'id = :id', ['id' => $fid]);
        unset($d['name']);
        $d['deductions_enabled'] = $request->boolean('deductions_enabled') ? '1' : '0';
        $d['muhasabah_reminder'] = $request->boolean('muhasabah_reminder') ? '1' : '0';
        foreach ($d as $k => $v) {
            Settings::set($fid, $k, (string) $v);
        }
        Audit::log('settings.family');
        return back()->with('success', 'Tetapan keluarga disimpan.');
    }

    /** Peringatan malam kepada anak dan ringkasan kepada ibu bapa. */
    public function reminders(Request $request)
    {
        $d = $request->validate(['remind_child_at' => 'required|date_format:H:i|before_or_equal:22:00', 'remind_parent_at' => 'required|date_format:H:i'],
            ['remind_child_at.before_or_equal' => 'Pilih masa sebelum jam 10 malam supaya tidur anak tidak terganggu.'],
            ['remind_child_at' => 'masa peringatan anak', 'remind_parent_at' => 'masa ringkasan ibu bapa']);
        foreach (['remind_child', 'remind_parent'] as $k) {
            Settings::set(Ctx::familyId(), $k, $request->boolean($k) ? '1' : '0');
            Settings::set(Ctx::familyId(), "{$k}_at", $d["{$k}_at"]);
        }
        Audit::log('settings.reminders');
        return redirect()->to(route('parent.settings') . '#notifikasi')->with('success', 'Masa peringatan disimpan.');
    }

    public function domains(Request $request)
    {
        $fid = Ctx::familyId();
        $w = $request->validate(['weight' => 'required|array', 'weight.*' => 'numeric|min:0|max:100'])['weight'];
        foreach ($w as $id => $val) {
            Sql::update('domains', ['weight' => (float) $val], 'id = :id AND family_id = :fid', ['id' => (int) $id, 'fid' => $fid]);
        }
        $sum = array_sum(array_map('floatval', $w));
        Audit::log('settings.domains');
        return back()->with($sum == 100 ? 'success' : 'warning',
            $sum == 100 ? 'Pemberat domain disimpan.' : "Pemberat disimpan. Jumlah semasa ialah $sum% — sistem akan menormalkan secara automatik, tetapi disyorkan jumlahnya 100%.");
    }

    public function addParent(Request $request)
    {
        $fid = Ctx::familyId();
        $d = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'relation' => ['required', Rule::in(['ayah', 'ibu', 'penjaga'])],
            'password' => 'required|string|min:8',
        ], [], ['name' => 'nama', 'email' => 'e-mel', 'password' => 'kata laluan']);
        $uid = Sql::transaction(function () use ($d, $fid) {
            $uid = Sql::insert('users', [
                'name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => Hash::make($d['password']),
                'avatar' => $d['relation'] === 'ibu' ? '🧕' : '🧔',
            ]);
            Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $uid, 'role' => 'parent', 'relation' => $d['relation']]);
            return $uid;
        });
        Audit::log('parent.add', 'user', $uid);
        return back()->with('success', "Akaun {$d['name']} ditambah. Kongsikan e-mel dan kata laluan sementara secara peribadi.");
    }

    public function account(Request $request)
    {
        $u = auth()->user();
        $request->merge(['avatar' => picked_emoji($request)]);
        $d = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'avatar' => ['nullable', new \App\Rules\Emoji],
            'pin' => 'nullable|digits_between:4,6',
            'current_password' => 'nullable|required_with:new_password|string',
            'new_password' => 'nullable|string|min:8|confirmed',
        ], [], ['pin' => 'PIN', 'new_password' => 'kata laluan baharu', 'current_password' => 'kata laluan semasa']);
        $upd = ['name' => $d['name'], 'avatar' => $d['avatar'] ?: $u->avatar];
        if (!empty($d['new_password'])) {
            if (!Hash::check($d['current_password'], $u->password)) {
                return back()->with('danger', 'Kata laluan semasa tidak tepat.');
            }
        }
        if (!empty($d['pin'])) {
            $upd['pin_hash'] = Hash::make($d['pin']);
        }
        if ($request->boolean('remove_pin')) {
            $upd['pin_hash'] = null;
        }
        Sql::update('users', $upd, 'id = :id', ['id' => $u->id]);
        if (!empty($d['new_password'])) {
            $u->refresh()->changePassword($d['new_password']);
        }
        Audit::log('account.update', 'user', $u->id);
        return back()->with('success', 'Akaun anda dikemas kini.');
    }
}
