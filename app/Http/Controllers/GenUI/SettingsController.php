<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Capabilities;
use App\GenUI\Settings;
use App\GenUI\Support\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\UpdateGenUISettingsRequest;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** Admin settings for AI reports (§26/§69), with what this server can really export. */
class SettingsController extends Controller
{
    public function __construct(private Settings $settings, private Audit $audit) {}

    public function edit(Request $request, Capabilities $capabilities): View
    {
        return view('genui.settings', [
            'settings' => $this->settings->all(),
            'roles' => RoleCatalog::roles(),
            'formats' => $capabilities->formats(),
        ]);
    }

    public function update(UpdateGenUISettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->settings->set($data, $request->user()->id);
        Cache::forget('genui.capabilities');
        $this->audit->log('settings.update', $request->user()->id, ['keys' => array_keys($data)], 'web');

        return redirect()->route('genui.settings.edit')->with('success', 'AI report settings saved.');
    }
}
