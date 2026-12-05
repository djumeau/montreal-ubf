<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The rich text field of the dashboards (inputs.rich-text): the editor starts with the HTML given, sends it in a
 * hidden field, and its toolbar buttons have names (and the white border of every button).
 */
class RichTextComponentTest extends TestCase
{
    private function render(string $template, array $data = []): string
    {
        return Blade::render($template, $data);
    }

    public function test_it_starts_with_the_html_given_and_sends_it_in_a_hidden_field(): void
    {
        $html = $this->render('<x-inputs.rich-text name="description_en" label="Description (English)" :value="$value" />',
            ['value' => '<p>A <strong>Christmas</strong> service</p>']);

        // The HTML is handed to Alpine as a JavaScript string (escaped), never printed as page markup
        $this->assertStringContainsString("richText('\\u003Cp\\u003EA \\u003Cstrong\\u003EChristmas", $html);
        $this->assertStringNotContainsString('<p>A <strong>Christmas</strong> service</p>', $html);

        $this->assertStringContainsString('<input type="hidden" name="description_en" :value="html">', $html);
        $this->assertStringContainsString('contenteditable="true" role="textbox" aria-multiline="true"', $html);
        $this->assertStringContainsString('Description (English)', $html);
    }

    public function test_toolbar_buttons_have_names_and_a_white_border(): void
    {
        app()->setLocale('en_CA');
        $html = $this->render('<x-inputs.rich-text name="description_en" label="Description" />');

        foreach (['Bold', 'Italic', 'Underline', 'Heading', 'Bulleted list', 'Numbered list', 'Link', 'Clear formatting'] as $name) {
            $this->assertStringContainsString('aria-label="' . $name . '"', $html);
        }

        $this->assertSame(8, substr_count($html, 'border border-white'));
        $this->assertStringContainsString('data-link-prompt="Address of the link (empty to remove it):"', $html);
    }

    public function test_it_can_be_bound_to_an_alpine_form_and_show_an_error(): void
    {
        $html = $this->render('<x-inputs.rich-text name="post_event_summary_fr" label="Résumé" model="form.post_event_summary_fr" error="Trop long" />');

        $this->assertStringContainsString('x-modelable="html" x-model="form.post_event_summary_fr"', $html);
        $this->assertStringContainsString('border-red-500', $html);
        $this->assertStringContainsString('Trop long', $html);
    }
}
