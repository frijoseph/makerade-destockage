<?php

namespace App\Http\Controllers;

use App\Http\Middleware\MaintenanceMode;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MaintenanceAccessController extends Controller
{
    /**
     * Lets a visitor past the maintenance page when they know the access password.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']], [
            'password.required' => 'Saisissez le mot de passe.',
        ]);

        $password = (string) Setting::get('maintenance_password');

        if ($password === '' || ! hash_equals($password, $data['password'])) {
            return back()->withErrors(['password' => 'Mot de passe incorrect.'])->with('maintenance_open', true);
        }

        $request->session()->regenerate();
        $request->session()->put(MaintenanceMode::SESSION_KEY, MaintenanceMode::token($password));

        return redirect()->route('home');
    }
}
