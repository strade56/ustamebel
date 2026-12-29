<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConsentController extends Controller
{
    /** Shaxsiy ma’lumotlarni qayta ishlashga rozilik (SEC-23): vaqt va shartlar versiyasi saqlanadi. */
    public function store(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['consent_at' => now(), 'consent_version' => User::CONSENT_VERSION])->save();
        AuditLog::record('user.consented', $request->user(), ['meta' => ['version' => User::CONSENT_VERSION]]);

        return back();
    }
}
