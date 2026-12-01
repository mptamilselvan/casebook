<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Usage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'maxStorageGb' => Setting::maxStorageGb(),
            'storageUsed' => Usage::storageAmount(Usage::storageUsedBytes()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'max_storage_gb' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        Setting::put(
            Setting::MAX_STORAGE_GB,
            isset($data['max_storage_gb']) ? (string) $data['max_storage_gb'] : null,
        );

        return redirect()
            ->route('admin.settings.edit')
            ->with('status', 'Storage limit saved.');
    }
}
