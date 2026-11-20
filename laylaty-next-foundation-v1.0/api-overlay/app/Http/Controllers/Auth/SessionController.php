<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $validated = $request->validate([
            'name' => ['required','string','min:2','max:120'],
            'email' => ['required','email','max:254','unique:users,email'],
            'password' => ['required','string',Password::min(12)->mixedCase()->numbers(),'confirmed'],
        ]);
        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
                'password' => Hash::make($validated['password']),
            ]);
            $user->forceFill(['membership_number' => 'LY-'.str_pad((string) $user->id, 9, '0', STR_PAD_LEFT)])->save();
            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        return response()->json(['user' => $user->only(['id','name','email','membership_number'])], 201);
    }
    public function login(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required','email'], 'password' => ['required','string'],
        ]);
        if (!Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => ['بيانات الدخول غير صحيحة.']]);
        }
        $request->session()->regenerate();
        return response()->json(['user' => $request->user()->only(['id','name','email','membership_number'])]);
    }
    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['ok' => true]);
    }
}
