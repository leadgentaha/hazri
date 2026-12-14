<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SystemChecks;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemStatusController extends Controller
{
    public function __invoke(Request $request, SystemChecks $checks): View
    {
        $results = collect($checks->run());

        return view('admin.system.index', [
            'groups' => $results->groupBy('group'),
            'counts' => $results->countBy('status'),
            'secureRequest' => $request->isSecure(),
        ]);
    }
}
