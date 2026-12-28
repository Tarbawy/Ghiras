<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityForms;
use App\Services\FamilyService;
use App\Services\QuranText;
use App\Services\Settings;
use App\Support\Audit;
use App\Support\Sql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;

/** Pentadbir sistem: keluarga, templat amalan, tetapan sistem dan kemaskini skema. */
class AdminController extends Controller
{
    public function index()
    {
        $families = Sql::all(
            "SELECT f.*,
                (SELECT COUNT(*) FROM family_members m WHERE m.family_id = f.id AND m.role = 'parent') AS parents,
                (SELECT COUNT(*) FROM family_members m WHERE m.family_id = f.id AND m.role = 'child') AS children,
                (SELECT MAX(l.created_at) FROM activity_logs l WHERE l.family_id = f.id) AS last_activity
             FROM families f ORDER BY f.created_at DESC"
        );
        $stats = [
            'families' => count($families),
            'children' => (int) Sql::value("SELECT COUNT(*) FROM family_members WHERE role = 'child'"),
            'logs_today' => (int) Sql::value('SELECT COUNT(*) FROM activity_logs WHERE log_date = ?', [today_str()]),
            'logs_total' => (int) Sql::value('SELECT COUNT(*) FROM activity_logs'),
        ];
        return view('admin.index', [
            'families' => $families, 'stats' => $stats,
            'parents' => collect(Sql::all(
                "SELECT m.family_id, m.relation, u.id, u.name, u.email, u.avatar, u.must_change_password, u.system_role = 'admin' AS is_admin
                 FROM family_members m JOIN users u ON u.id = m.user_id
                 WHERE m.role = 'parent' ORDER BY m.id"
            ))->groupBy('family_id'),
            'allowRegistration' => Settings::get(null, 'allow_registration', '1') === '1',
            'envRegistration' => (bool) config('ghiras.allow_registration'),
            'myFamily' => FamilyService::parentFamilyOf((int) auth()->id()),
        ]);
    }

    /** Cipta keluarga: sama ada untuk pentadbir sendiri, atau dengan akaun ibu/bapa baharu. */
    public function createFamily(Request $request)
    {
        $self = $request->input('owner') === 'self';
        $data = $request->validate([
            'family' => 'required|string|min:2|max:120',
            'relation' => ['required', Rule::in(['ayah', 'ibu', 'penjaga'])],
            'owner' => ['required', Rule::in(['self', 'new'])],
            'name' => [Rule::requiredIf(!$self), 'nullable', 'string', 'min:2', 'max:120'],
            'email' => [Rule::requiredIf(!$self), 'nullable', 'email', 'max:190', 'unique:users,email'],
            'password' => [Rule::requiredIf(!$self), 'nullable', 'string', 'min:8'],
        ], [], ['family' => 'nama keluarga', 'relation' => 'hubungan', 'name' => 'nama ibu/bapa', 'email' => 'e-mel', 'password' => 'kata laluan']);

        if ($self) {
            $uid = (int) auth()->id();
            $fid = FamilyService::createForUser($data['family'], $uid, $data['relation']);
            Audit::log('admin.family.create', 'family', $fid, ['owner' => 'self']);
            session(['fid' => $fid, 'role' => 'parent']);
            $code = Sql::value('SELECT code FROM families WHERE id = ?', [$fid]);
            return redirect()->route('parent.children.create')
                ->with('success', "Keluarga {$data['family']} dicipta (kod keluarga: $code). Anda kini dalam mod ibu bapa. Langkah seterusnya: tambah profil anak, kemudian tambah isteri/suami di Tetapan.");
        }

        $r = FamilyService::create($data['family'], $data['name'], $data['email'], $data['password'], $data['relation']);
        Audit::log('admin.family.create', 'family', $r['family_id'], ['owner' => 'new']);
        $code = Sql::value('SELECT code FROM families WHERE id = ?', [$r['family_id']]);
        return back()->with('success', "Keluarga {$data['family']} dicipta (kod keluarga: $code). Ibu/bapa boleh log masuk dengan {$data['email']}.");
    }

    /** Pentadbir yang juga ibu/bapa: masuk ke mod keluarga sendiri. */
    public function enterFamily()
    {
        $fid = FamilyService::parentFamilyOf((int) auth()->id());
        if (!$fid) {
            return back()->with('warning', 'Anda belum mempunyai keluarga. Cipta keluarga anda dahulu.');
        }
        session(['fid' => $fid, 'role' => 'parent']);
        return redirect()->route('parent.home');
    }

    public function toggleFamily(int $family)
    {
        $f = Sql::one('SELECT * FROM families WHERE id = ?', [$family]);
        abort_unless($f, 404);
        Sql::update('families', ['is_active' => $f['is_active'] ? 0 : 1], 'id = :id', ['id' => $family]);
        Audit::log('admin.family.toggle', 'family', $family);
        return back()->with('success', $f['is_active'] ? "Keluarga {$f['name']} dinyahaktifkan." : "Keluarga {$f['name']} diaktifkan.");
    }

    /**
     * Kata laluan sementara untuk ibu bapa yang terlupa. Pemiliknya mesti menukarnya selepas log masuk.
     * Akaun pentadbir tidak termasuk: gunakan Tetapan, atau `ghiras:admin` pada pelayan.
     */
    public function resetPassword(Request $request, int $user)
    {
        $u = User::findOrFail($user);
        $fid = Sql::value("SELECT family_id FROM family_members WHERE user_id = ? AND role = 'parent'", [$user]);
        abort_unless($fid, 404);
        abort_if($u->isAdmin(), 403);
        $data = $request->validateWithBag("reset$user", ['password' => 'required|string|min:8|max:200'], [], ['password' => 'kata laluan sementara']);
        $u->forceFill(['password' => $data['password'], 'must_change_password' => true])->save();
        Audit::log('admin.password.reset', 'user', $user, ['family_id' => (int) $fid]);
        return redirect()->route('admin.home')
            ->with('success', "Kata laluan sementara untuk {$u->name} telah ditetapkan. Sampaikan kepadanya secara peribadi; dia akan diminta menukarnya selepas log masuk.");
    }

    public function templates()
    {
        return view('admin.templates', [
            'domains' => Sql::all('SELECT * FROM domains WHERE family_id IS NULL ORDER BY sort_order'),
            'activities' => Sql::all('SELECT a.*, d.name AS domain_name FROM activities a JOIN domains d ON d.id = a.domain_id WHERE a.family_id IS NULL ORDER BY d.sort_order, a.sort_order, a.id'),
        ]);
    }

    public function saveTemplate(Request $request)
    {
        $d = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|min:2|max:120',
            'icon' => ['nullable', new \App\Rules\Emoji],
            'domain_id' => ['required', 'integer', Rule::exists('domains', 'id')->whereNull('family_id')],
            'kind' => ['required', Rule::in(['scheduled', 'repeatable'])],
            'points' => 'required|integer|min:1|max:500',
            'unit_label' => 'nullable|string|max:30',
            'verification' => ['required', Rule::in(['self', 'approval', 'parent'])],
            'form_type' => ['sometimes', 'required', Rule::in(array_keys(ActivityForms::TYPES))],
            'photo_mode' => ['sometimes', 'required', Rule::in(array_keys(ActivityForms::PHOTO_MODES))],
        ]);
        $d['per_unit'] = $request->boolean('per_unit') && !empty($d['unit_label']) ? 1 : 0;
        $d['is_active'] = $request->boolean('is_active', true) ? 1 : 0;
        $id = $d['id'] ?? null;
        unset($d['id']);
        if ($id) {
            Sql::update('activities', $d, 'id = :id AND family_id IS NULL', ['id' => $id]);
        } else {
            $id = Sql::insert('activities', $d + ['family_id' => null, 'sort_order' => 1000]);
        }
        Audit::log('admin.template.save', 'activity', (int) $id);
        return back()->with('success', 'Templat disimpan. Ia akan digunakan untuk keluarga yang mendaftar selepas ini.');
    }

    public function settings(Request $request)
    {
        Settings::set(null, 'allow_registration', $request->boolean('allow_registration') ? '1' : '0');
        Audit::log('admin.settings');
        return back()->with('success', 'Tetapan sistem disimpan.');
    }

    /** Muat turun terjemahan al-Quran ke pelayan ini (tiada SSH diperlukan). */
    public function translation()
    {
        try {
            QuranText::downloadTranslation();
        } catch (\RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return back()->with('success', 'Terjemahan al-Quran dimuat turun. Maksud kini dipaparkan di bawah setiap ayat.');
    }

    public function maintenance()
    {
        Artisan::call('migrate:status', ['--pending' => true, '--no-ansi' => true]);
        return view('admin.maintenance', [
            'status' => trim(Artisan::output()),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'version' => config('ghiras.version'),
            'translation' => QuranText::hasTranslation(),
        ]);
    }

    /** Untuk hosting tanpa SSH: jalankan migrasi & seeder dari pelayar. */
    public function runMaintenance(Request $request)
    {
        $out = '';
        Artisan::call('migrate', ['--force' => true, '--no-ansi' => true]);
        $out .= Artisan::output();
        Artisan::call('db:seed', ['--force' => true, '--no-ansi' => true]);
        $out .= Artisan::output();
        Artisan::call('optimize:clear', ['--no-ansi' => true]);
        $out .= Artisan::output();
        Audit::log('admin.maintenance');
        return back()->with('success', 'Kemaskini sistem selesai.')->with('output', $out);
    }
}
