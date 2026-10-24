<?php

namespace App\Http\Controllers;

use App\Models\Group;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $group = Group::defaultGroup();
        $membership = $group && Gate::allows('view', $group)
            ? $group->memberships()->where('user_id', $request->user()->id)->first()
            : null;

        return view('dashboard', ['group' => $membership ? $group : null, 'membership' => $membership]);
    }
}
