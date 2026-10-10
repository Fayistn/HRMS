<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    /**
     * Display tamper-evident activity logs table.
     */
    public function index(Request $request): View
    {
        $query = AuditLog::with(['user.employee']);

        if ($request->filled('action')) {
            $query->where('action', 'like', '%' . $request->input('action') . '%');
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [
                $request->input('start_date') . ' 00:00:00',
                $request->input('end_date') . ' 23:59:59',
            ]);
        }

        $logs = $query->orderBy('id', 'desc')->paginate(25);
        $users = User::all();

        return view('tenant.audit_logs.index', [
            'logs'  => $logs,
            'users' => $users,
        ]);
    }
}
