<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->hasRole('admin') && User::role('admin')->count() <= 1) {
            return Redirect::route('profile.edit')
                ->with('error', 'Tidak dapat menghapus admin terakhir pada sistem.');
        }

        if ($user->pembayaranSpps()->exists()) {
            return Redirect::route('profile.edit')
                ->with('error', 'Akun tidak dapat dihapus karena tercatat sebagai pencatat transaksi SPP.');
        }

        Log::warning('Pengguna menghapus akun sendiri.', [
            'user_id' => $user->id,
            'nip' => $user->nip,
            'ip' => $request->ip(),
        ]);

        Auth::logout();

        $user->kelas()->detach();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
