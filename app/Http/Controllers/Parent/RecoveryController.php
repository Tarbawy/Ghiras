<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\Notices;
use App\Services\Recovery;
use App\Support\Ctx;
use Illuminate\Http\Request;
use RuntimeException;

class RecoveryController extends Controller
{
    /** Peraturan medan tugasan, dikongsi dengan borang Markah. */
    public static function taskRules(bool $required): array
    {
        return [
            'task' => [$required ? 'required' : 'nullable', 'string', 'max:255'],
            'guidance' => 'nullable|string|max:500',
            'due_on' => 'nullable|date_format:Y-m-d|after_or_equal:today',
            'needs_reflection' => 'nullable|boolean',
        ];
    }

    public const LABELS = ['task' => 'tugasan', 'guidance' => 'pesanan', 'due_on' => 'tarikh', 'comment' => 'komen'];

    public function index()
    {
        return view('parent.recovery.index', Recovery::board(Ctx::familyId()));
    }

    public function show(int $tx)
    {
        $r = Recovery::find(Ctx::familyId(), $tx);
        abort_unless($r, 404);
        return view('parent.recovery.show', ['r' => $r]);
    }

    public function assign(Request $request, int $tx)
    {
        $d = $request->validate(self::taskRules(true), [], self::LABELS);
        return $this->act($tx, fn () => Recovery::assign(Ctx::familyId(), auth()->id(), $tx, $d), 'task', 'Tugasan pemulihan disimpan. Anak akan melihatnya di skrin Utama.');
    }

    public function review(Request $request, int $tx)
    {
        $d = $request->validate(['action' => 'required|in:approve,return', 'comment' => 'nullable|string|max:500'], [], self::LABELS);
        $ok = $d['action'] === 'approve';
        return $this->act($tx, fn () => Recovery::review(Ctx::familyId(), auth()->id(), $tx, $ok, $d['comment'] ?? null), $ok ? 'approved' : 'again',
            $ok ? 'Alhamdulillah, tugasan disahkan dan GP dikembalikan.' : 'Dikembalikan kepada anak bersama komen anda.');
    }

    public function cancel(int $tx)
    {
        return $this->act($tx, fn () => Recovery::cancel(Ctx::familyId(), auth()->id(), $tx), null, 'Potongan dibatalkan dan GP dikembalikan.');
    }

    private function act(int $tx, callable $fn, ?string $notice, string $success)
    {
        $r = Recovery::find(Ctx::familyId(), $tx);
        abort_unless($r, 404);
        $new = $notice !== 'task' || !$r['id']; // tugasan yang hanya disunting tidak diberitahu semula
        try {
            $fn();
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        if ($notice && $new) {
            Notices::children(Ctx::familyId(), [$r['child_id']], $notice);
        }
        return redirect()->route('parent.recovery')->with('success', $success);
    }
}
