<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A prayer topic as the JSON API sends it, with its subtopics when they were loaded
 * (the controller loads only the subtopics open to the request's role).
 *
 * @mixin \App\Models\PrayerTopic
 */
class PrayerTopicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'min_role' => $this->min_role->value,
            'topic' => ['en' => $this->topic_en, 'fr' => $this->topic_fr],
            'answered' => $this->answered,
            'url' => $this->url,
            'image' => $this->image_url,
            'subtopics' => self::collection($this->whenLoaded('subtopics')),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
