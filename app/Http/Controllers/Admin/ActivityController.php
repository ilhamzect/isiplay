<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\SortsTable;
use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    use SortsTable;

    public function __invoke(Request $request): View
    {
        $query = AdminActivity::with('user:id,name');
        $this->sortTable($query, $request, ['time' => 'created_at', 'action' => 'action', 'ip' => 'ip'], 'time');

        if ($userId = $request->integer('user')) {
            $query->where('user_id', $userId);
        }
        if ($request->query('type') === 'login') {
            $query->whereIn('action', ['login', 'login_failed', 'admin.logout']);
        }

        return view('admin.activity.index', [
            'activities' => $query->paginate(50)->withQueryString(),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'keepDays' => AdminActivity::KEEP_DAYS,
        ]);
    }
}
