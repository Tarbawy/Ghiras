<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Tukar kata laluan sementara yang ditetapkan oleh pentadbir (EnsureRole menghala ke sini sehingga ia ditukar). */
class PasswordController extends Controller
{
    public function show()
    {
        if (!auth()->user()->must_change_password) {
            return redirect(Ctx::home());
        }
        return view('auth.change-password', ['me' => auth()->user()]);
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        if (!$user->must_change_password) {
            return redirect(Ctx::home());
        }
        // Kata laluan sementara diminta semula kerana pemilik mungkin masuk dengan PIN peranti keluarga
        $d = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed|different:current_password',
        ], ['new_password.different' => 'Kata laluan baharu mesti berbeza daripada kata laluan sementara.'],
            ['current_password' => 'kata laluan sementara', 'new_password' => 'kata laluan baharu']);
        if (!Hash::check($d['current_password'], $user->password)) {
            return back()->with('danger', 'Kata laluan sementara tidak tepat.');
        }
        $user->changePassword($d['new_password']);
        Audit::log('account.password', 'user', $user->id);
        return redirect(Ctx::home())->with('success', 'Kata laluan baharu anda telah disimpan.');
    }
}
