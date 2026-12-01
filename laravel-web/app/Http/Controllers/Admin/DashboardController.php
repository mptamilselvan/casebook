<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourtCase;
use App\Models\User;
use App\Support\Usage;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'userCount' => User::query()->count(),
            'caseCount' => CourtCase::query()->withoutGlobalScope('owner')->count(),
            'storageUsed' => Usage::storageAmount(Usage::storageUsedBytes()),
        ]);
    }
}
