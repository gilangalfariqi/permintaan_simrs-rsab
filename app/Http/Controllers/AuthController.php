<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

class AuthController extends Controller
{
    //
    public function login()
    {
        return view('auth.login');
    }

    public function do_login(Request $request)
    {
        $username = $request->username;
        $password = $request->password;

        try {
            $get_user = User::where('username', $username)->where('is_active', 1)->first();
            if(!$get_user){
                return redirect()->back()->with('error', 'Username dan password salah!!');
            }

            if($get_user && Hash::check($password, $get_user->password)){
                Session::put([
                    'user_id' => $get_user->id,
                    'name' => $get_user->name,
                    'username' => $get_user->username,
                    'email' => $get_user->email,
                    'role_id' => $get_user->role_id,
                    'is_teknisi' => $get_user->is_teknisi
                ]);

                return redirect('/admin/dashboard_komplain');
            } else {
                return redirect()->back()->with('error', 'Username dan password salah!!');
            }

        } catch (\Throwable $e) {
            dd($e->getMessage());
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

     public function logout()
    {
        Session::flush();
        return redirect('/login');
    }
}
