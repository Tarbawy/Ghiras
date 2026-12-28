<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\QuizBank;
use App\Services\Settings;
use App\Services\Together;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Tetapan permainan bersama, semakan soalan sirah dan rekod permainan. */
class TogetherController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        $set = [];
        foreach (['on', 'from', 'until', 'cap', 'team', 'win', 'join'] as $k) {
            $set[$k] = Settings::get($fid, "party_$k");
        }
        return view('parent.shop.together', ['set' => $set, 'history' => Together::history($fid), 'sirah' => QuizBank::sirah(), 'closed' => QuizBank::closedSirah($fid)]);
    }

    public function save(Request $request)
    {
        $d = $request->validate([
            'from' => 'required|date_format:H:i', 'until' => 'required|date_format:H:i', 'cap' => 'required|integer|min:0|max:200',
            'team' => 'required|integer|min:0|max:100', 'win' => 'required|integer|min:0|max:100', 'join' => 'required|integer|min:0|max:100',
        ], [], ['from' => 'waktu mula', 'until' => 'waktu tamat', 'cap' => 'had GP sehari', 'team' => 'GP misi bersama', 'win' => 'GP menang', 'join' => 'GP menyertai']);
        try {
            Together::saveSettings(Ctx::familyId(), ['on' => $request->boolean('on') ? 1 : 0] + $d);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.together')->with('success', $request->boolean('on') ? 'Tetapan permainan bersama disimpan.' : 'Tetapan disimpan. Permainan bersama ditutup.');
    }

    public function sirah(Request $request)
    {
        $d = $request->validate(['open' => 'nullable|array', 'open.*' => ['string', Rule::in(array_keys(QuizBank::sirah()))]]);
        Together::saveSirah(Ctx::familyId(), $d['open'] ?? []);
        return redirect()->route('parent.together')->with('success', 'Pilihan soalan sirah disimpan.');
    }
}
