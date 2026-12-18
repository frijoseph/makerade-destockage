<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ], [], ['name' => 'nom', 'email' => 'e-mail']);

        $user->update($data);

        return back()->with('status', 'Profil mis à jour.');
    }

    /**
     * First login with a provisional password: the account must choose its own before anything else.
     */
    public function forceForm(Request $request): View|RedirectResponse
    {
        return $request->user()->must_change_password ? view('admin.auth.force-password') : redirect()->route('admin.dashboard');
    }

    public function forceUpdate(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ], [
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ], ['password' => 'nouveau mot de passe']);

        $user = $request->user();

        if (Hash::check($request->string('password')->toString(), $user->password)) {
            return back()->withErrors(['password' => 'Choisissez un mot de passe différent du mot de passe provisoire.']);
        }

        $user->forceFill(['password' => Hash::make($request->string('password')->toString()), 'must_change_password' => false])->save();

        return redirect()->route('admin.dashboard')->with('status', 'Mot de passe enregistré. Bienvenue !');
    }

    public function password(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ], [
            'current_password.current_password' => 'Le mot de passe actuel est incorrect.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ], ['current_password' => 'mot de passe actuel', 'password' => 'nouveau mot de passe']);

        $request->user()->forceFill(['password' => Hash::make($request->string('password')->toString()), 'must_change_password' => false])->save();

        return back()->with('status', 'Mot de passe modifié.');
    }
}
