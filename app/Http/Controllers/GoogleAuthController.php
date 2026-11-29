<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DefaultCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to Google's OAuth authorization page.
     */
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the Google OAuth callback and authenticate or register the user.
     *
     * Flow:
     *  - Validate that the Google email is verified.
     *  - If a user with the same google_id exists → log in directly.
     *  - If a user with the same email exists (manual account) → link google_id and log in.
     *  - Otherwise → create a new account with 17 default categories and log in.
     */
    public function callback(DefaultCategoryService $defaultCategoryService): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect()
                ->route('login')
                ->with('error', 'Autentikasi Google gagal atau dibatalkan. Silakan coba lagi.');
        }

        // Tolak akun Google yang emailnya belum terverifikasi
        if (! ($googleUser->user['email_verified'] ?? false)) {
            return redirect()
                ->route('login')
                ->with('error', 'Email Google Anda belum terverifikasi. Verifikasi email terlebih dahulu sebelum masuk.');
        }

        try {
            // Kasus A: Pengguna sudah pernah login via Google (google_id cocok)
            $existingByGoogleId = User::where('google_id', $googleUser->getId())->first();

            if ($existingByGoogleId !== null) {
                Auth::login($existingByGoogleId, true);

                return redirect()
                    ->route('dashboard')
                    ->with('success', 'Selamat datang kembali, '.$existingByGoogleId->name.'!');
            }

            // Kasus B: Email sudah ada dari registrasi manual → tautkan akun Google
            $existingByEmail = User::where('email', $googleUser->getEmail())->first();

            if ($existingByEmail !== null) {
                $existingByEmail->update([
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                    'email_verified_at' => $existingByEmail->email_verified_at ?? now(),
                ]);

                Auth::login($existingByEmail, true);

                return redirect()
                    ->route('dashboard')
                    ->with('success', 'Akun Google Anda berhasil ditautkan. Selamat datang, '.$existingByEmail->name.'!');
            }

            // Kasus C: Pengguna baru → buat akun dan 17 kategori default dalam satu transaksi
            $newUser = DB::transaction(function () use ($googleUser, $defaultCategoryService): User {
                $user = User::create([
                    'name' => $googleUser->getName(),
                    'email' => $googleUser->getEmail(),
                    'password' => null,
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                    'email_verified_at' => now(),
                ]);

                $defaultCategoryService->createForUser($user);

                return $user;
            });

            Auth::login($newUser, true);

            return redirect()
                ->route('dashboard')
                ->with('success', 'Akun berhasil dibuat! Kategori pemasukan dan pengeluaran awal telah disiapkan untuk Anda.');

        } catch (Throwable $exception) {
            Log::error('Gagal memproses akun Google saat callback OAuth.', [
                'email' => $googleUser->getEmail(),
                'exception' => $exception,
            ]);

            return redirect()
                ->route('login')
                ->with('error', 'Terjadi kesalahan saat memproses akun Google Anda. Silakan coba lagi.');
        }
    }
}
