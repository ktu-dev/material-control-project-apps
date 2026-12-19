<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(Auth::user()->role === 'superadmin', 403);

        $q = trim((string) $request->q);
        $modul = $request->modul ?: null;
        $user = $request->user_name ?: null;
        $hull = $request->hull ?: null;

        $logs = ActivityLog::query()
            ->when($hull, fn ($x) => $x->where('hull_no', $hull))
            ->when($modul, fn ($x) => $x->where('modul', $modul))
            ->when($user, fn ($x) => $x->where('username', $user))
            ->when($q !== '', fn ($x) => $x->where('keterangan', 'like', '%'.addcslashes($q, '\\%_').'%'))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $hulls = ActivityLog::query()->whereNotNull('hull_no')->distinct()->orderBy('hull_no')->pluck('hull_no');
        $moduls = ActivityLog::query()->distinct()->orderBy('modul')->pluck('modul');
        $users = ActivityLog::query()->distinct()->orderBy('username')->pluck('username');

        return view('activity-logs.index', compact('logs', 'hulls', 'moduls', 'users', 'q', 'modul', 'user', 'hull'));
    }
}
