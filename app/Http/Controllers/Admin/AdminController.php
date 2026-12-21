<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            'allowRegistration' => Settings::get(null, 'allow_registration', '1') === '1',
            'envRegistration' => (bool) config('ghiras.allow_registration'),
        ]);
    }

    public function toggleFamily(int $family)
    {
        $f = Sql::one('SELECT * FROM families WHERE id = ?', [$family]);
        abort_unless($f, 404);
        Sql::update('families', ['is_active' => $f['is_active'] ? 0 : 1], 'id = :id', ['id' => $family]);
        Audit::log('admin.family.toggle', 'family', $family);
        return back()->with('success', $f['is_active'] ? "Keluarga {$f['name']} dinyahaktifkan." : "Keluarga {$f['name']} diaktifkan.");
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
            'icon' => 'nullable|string|max:16',
            'domain_id' => ['required', 'integer', Rule::exists('domains', 'id')->whereNull('family_id')],
            'kind' => ['required', Rule::in(['scheduled', 'repeatable'])],
            'points' => 'required|integer|min:1|max:500',
            'unit_label' => 'nullable|string|max:30',
            'verification' => ['required', Rule::in(['self', 'approval', 'parent'])],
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

    public function maintenance()
    {
        Artisan::call('migrate:status', ['--pending' => true, '--no-ansi' => true]);
        return view('admin.maintenance', [
            'status' => trim(Artisan::output()),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'version' => config('ghiras.version'),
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
