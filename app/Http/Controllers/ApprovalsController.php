<?php

namespace App\Http\Controllers;

use App\Support\PendingWork;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One place listing the work waiting on the signed-in user, limited to what
 * their permissions and branches allow them to act on.
 */
class ApprovalsController extends Controller
{
    public function __invoke(Request $request, PendingWork $pendingWork): View
    {
        $sections = $pendingWork->sections($request->user());

        return view('approvals.index', [
            'sections' => $sections,
            'total' => collect($sections)->sum(fn ($rows) => $rows->count()),
        ]);
    }
}
