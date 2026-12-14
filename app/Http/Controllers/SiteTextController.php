<?php

namespace App\Http\Controllers;

use App\Support\SiteText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SiteTextController extends Controller
{
    // @desc Save the home page's title, the site's description and what its image shows, for search results and link previews, in both languages
    // @route PUT /manage-home-page/site-text
    public function update(Request $request): RedirectResponse
    {
        // Double layer check at the controller endpoint
        if (!$request->user()->canManageRoles()) {
            abort(403, __('home/index.unauthorized'));
        }

        // One line of plain text each, cleaned before its length is checked
        $request->merge(collect($request->only(SiteText::fields()))
            ->map(fn ($text) => is_string($text) ? (Str::squish(strip_tags($text)) ?: null) : $text)
            ->all());

        $rules = [];
        $names = [];
        foreach (SiteText::MAX as $name => $max) {
            foreach (array_keys(SiteText::LANGUAGES) as $language) {
                $rules["{$name}_{$language}"] = ['nullable', 'string', "max:{$max}"];
                $names["{$name}_{$language}"] = __("dashboard/manage-home-page/index.site_{$name}_{$language}");
            }
        }

        SiteText::save($request->validateWithBag('saveSiteText', $rules, [], $names));

        return back()->with('status', __('dashboard/manage-home-page/index.site_text_saved'));
    }
}
