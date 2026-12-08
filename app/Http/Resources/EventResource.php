<?php

namespace App\Http\Resources;

use App\Support\SafeHtml;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An event as the JSON API sends it. Only the fields listed here leave the site:
 * contact_email is left out, and a Zoom link is never sent (only "online": true).
 * Both languages are sent, so the calling site picks the one it shows.
 *
 * @mixin \App\Models\Event
 */
class EventResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        $online = $this->zoom_url !== null;

        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'min_role' => $this->minimum_profile->value,
            'title' => ['en' => $this->title_en, 'fr' => $this->title_fr],
            'description_html' => [
                'en' => SafeHtml::clean($this->description_en),
                'fr' => SafeHtml::clean($this->description_fr),
            ],
            'post_event_summary_html' => [
                'en' => SafeHtml::clean($this->post_event_summary_en),
                'fr' => SafeHtml::clean($this->post_event_summary_fr),
            ],
            // Montreal clock times with their offset (the app runs in Montreal time), e.g. "2026-12-13T11:00:00-05:00",
            // so the calling site shows 11:00, not 6:00
            'start' => $this->start_date->toIso8601String(),
            'end' => $this->has_end_date ? $this->end_date?->toIso8601String() : null,
            'recurring' => $this->recurring,
            'online' => $online,
            'location' => $online ? null : $this->location,
            'website_url' => $this->website_url,
            'images' => [
                'desktop' => $this->imageUrl('desktop'),
                'mobile' => $this->imageUrl('mobile'),
                'square' => $this->imageUrl('square'),
            ],
            'url' => ['en' => route('events.show', $this->resource), 'fr' => route('evenements.show', $this->resource)],
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
