<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Texts that present the site in search results and link previews (Facebook, WhatsApp, …), written on Manage Home Page:
 * the words after the site's name in the home page's title, the site's description, and what the link-preview image
 * shows, each in English and French.
 * Kept in a small file beside the link-preview image (see HeroImages), so there is no table.
 */
class SiteText
{
    public const FILE = HeroImages::DIRECTORY . '/site-text.json';

    // Longest text of each field, about what search results show. The title comes after "Montreal UBF | "
    public const MAX = ['title' => 50, 'description' => 160, 'image' => 125];

    public const LANGUAGES = ['en' => 'en_CA', 'fr' => 'fr_CA'];

    /**
     * The texts saved: ['title_en' => ?string, 'title_fr' => …, 'description_en' => …, 'description_fr' => …], null when not written.
     */
    public static function all(): array
    {
        $disk = Storage::disk(HeroImages::DISK);
        $saved = $disk->exists(self::FILE) ? json_decode((string) $disk->get(self::FILE), true) : null;
        $texts = [];

        foreach (self::fields() as $field) {
            $text = $saved[$field] ?? null;
            $texts[$field] = is_string($text) && trim($text) !== '' ? $text : null;
        }

        return $texts;
    }

    /**
     * Save the texts of the fields (see fields()); an empty one goes back to the site's own text.
     */
    public static function save(array $texts): void
    {
        Storage::disk(HeroImages::DISK)->put(
            self::FILE,
            json_encode(array_intersect_key($texts, array_flip(self::fields())), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        );
    }

    /**
     * Words after the site's name in the home page's title, in the language given (the current one by default); null when not written.
     */
    public static function title(?string $locale = null): ?string
    {
        return self::all()['title_' . self::language($locale)];
    }

    /**
     * Description of the site: the one written on Manage Home Page, else the one of lang/{locale}/seo.php.
     */
    public static function description(?string $locale = null): string
    {
        return self::all()['description_' . self::language($locale)] ?? __('seo.default_description', [], $locale);
    }

    /**
     * What the site's image (HeroImages::siteImage()) shows, for people who can't see it: the text written on Manage Home
     * Page, else the one of the church photo. Null for a slide nobody has described: better none than a wrong one.
     */
    public static function imageAlt(?string $locale = null): ?string
    {
        return self::all()['image_' . self::language($locale)]
            ?? (HeroImages::shareImage() ? null : __('seo.default_image_alt', [], $locale));
    }

    /**
     * Forget what the image shows, in both languages: called when the link-preview image changes.
     */
    public static function clearImageAlt(): void
    {
        if (Storage::disk(HeroImages::DISK)->exists(self::FILE)) {
            self::save(['image_en' => null, 'image_fr' => null] + self::all());
        }
    }

    /**
     * Field names: title_en, title_fr, description_en, description_fr, image_en, image_fr.
     */
    public static function fields(): array
    {
        $fields = [];

        foreach (array_keys(self::MAX) as $name) {
            foreach (array_keys(self::LANGUAGES) as $language) {
                $fields[] = "{$name}_{$language}";
            }
        }

        return $fields;
    }

    private static function language(?string $locale): string
    {
        return ($locale ?? app()->getLocale()) === 'fr_CA' ? 'fr' : 'en';
    }
}
