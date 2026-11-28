<?php

namespace App\Http\Controllers\Admin\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\WebsiteSettingRequest;
use App\Models\WebsiteSetting;
use App\Support\MediaPicker;
use App\Support\PublicImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class WebsiteSettingController extends Controller
{
    private const IMAGE_FIELDS = ['logo', 'white_logo', 'favicon', 'og_image'];

    public function edit(): View
    {
        $settings = $this->settings();

        if (request()->routeIs('admin.settings.*')) {
            if (! $settings->site_name) {
                $settings->update(['site_name' => config('app.name', 'Laravel')]);
            }

            return view('admin.settings.edit', compact('settings'));
        }

        return view('admin.website.settings.edit', [
            'websiteSetting' => $settings,
        ]);
    }

    public function update(WebsiteSettingRequest $request): RedirectResponse
    {
        $settings = $this->settings();
        $data = $request->safe()->except(['custom_js', ...self::IMAGE_FIELDS, ...MediaPicker::fieldInputs(self::IMAGE_FIELDS)]);
        if (! $request->user()?->isSuperAdmin() && array_key_exists('custom_css', $data)) {
            abort_unless(($data['custom_css'] ?: null) === ($settings->custom_css ?: null), 403);
            unset($data['custom_css']);
        }
        $oldImages = [];

        foreach (self::IMAGE_FIELDS as $field) {
            if ($request->hasFile($field)) {
                $data[$field] = PublicImage::store($request->file($field), 'settings');

                if ($settings->{$field}) {
                    $oldImages[] = $settings->{$field};
                }
            } elseif ($selectedPath = MediaPicker::selectedPath($request, $field)) {
                $data[$field] = $selectedPath;

                if ($settings->{$field} && $settings->{$field} !== $selectedPath) {
                    $oldImages[] = $settings->{$field};
                }
            } elseif (MediaPicker::shouldClear($request, $field)) {
                $data[$field] = null;

                if ($settings->{$field}) {
                    $oldImages[] = $settings->{$field};
                }
            }
        }

        $settings->update($data);

        foreach ($oldImages as $oldImage) {
            PublicImage::delete($oldImage);
        }

        $route = $request->routeIs('admin.settings.*')
            ? 'admin.settings.edit'
            : 'admin.website.settings.edit';

        return to_route($route)->with('success', 'Website settings updated successfully.');
    }

    private function settings(): WebsiteSetting
    {
        return WebsiteSetting::query()->firstOrCreate([], [
            'site_name' => null,
            'status' => true,
        ]);
    }
}
