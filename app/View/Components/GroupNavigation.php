<?php

namespace App\View\Components;

use App\Models\Group;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

class GroupNavigation extends Component
{
    public function __construct(public bool $sidebar = false) {}

    public function render(): View
    {
        $group = Group::defaultGroup();

        return view('components.group-navigation', ['group' => $group && Gate::allows('view', $group) ? $group : null]);
    }
}
