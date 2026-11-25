<?php

namespace App\Http\Controllers;

use App\Support\Countries;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Profile page. The forms post to Fortify's profile-information and password routes.
     */
    public function __invoke(Request $request): View
    {
        return view('profile', [
            'user' => $request->user(),
            'countries' => Countries::all(),
        ]);
    }
}
