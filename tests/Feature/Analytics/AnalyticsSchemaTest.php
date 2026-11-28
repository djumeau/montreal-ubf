<?php

namespace Tests\Feature\Analytics;

use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsMonth;
use App\Models\AnalyticsPageView;
use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudySeries;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function study(): BibleStudy
    {
        $book = BibleBook::create(['name_en' => 'John', 'abbreviation_en' => 'Jn', 'name_fr' => 'Jean', 'abbreviation_fr' => 'Jn', 'testament' => 'nt', 'chapters' => 21]);
        $series = StudySeries::create(['name_en' => "John's Gospel", 'name_fr' => "L'évangile de Jean", 'book_id' => $book->id]);

        return BibleStudy::create(['study_series_id' => $series->id, 'book_id' => $book->id, 'bible_passage' => '1:1-18', 'title_en' => 'The Word', 'title_fr' => 'La Parole']);
    }

    private function visit(): array
    {
        return [
            'occurred_at' => now(),
            'occurred_on' => today(),
            'visitor_key' => '0123456789abcdef',
            'browser' => 'Firefox',
            'os' => 'Windows',
            'device_type' => 'desktop',
        ];
    }

    public function test_download_history_stays_when_the_file_or_study_is_deleted(): void
    {
        $study = $this->study();
        $attachment = $study->attachments()->create(['locale' => 'fr_CA', 'type' => 'question_sheet', 'filename' => 'jn_01.01-18.q.fr', 'extension' => 'pdf']);

        $event = AnalyticsDocumentEvent::create($this->visit() + [
            'study_attachment_id' => $attachment->id,
            'bible_study_id' => $study->id,
            'document_name' => 'jn_01.01-18.q.fr.pdf',
            'document_locale' => 'fr_CA',
            'document_type' => 'question_sheet',
            'document_format' => 'pdf',
            'study_label' => 'Jn 1:1-18',
        ]);

        $this->assertSame(AnalyticsDocumentEvent::DOWNLOAD, $event->fresh()->event_type);
        $this->assertTrue($event->attachment->is($attachment));

        $study->delete(); // Its attachments go with it

        $event->refresh();
        $this->assertNull($event->study_attachment_id);
        $this->assertNull($event->bible_study_id);
        $this->assertSame('jn_01.01-18.q.fr.pdf', $event->document_name);
        $this->assertSame('Jn 1:1-18', $event->study_label);
    }

    public function test_page_views_keep_their_place(): void
    {
        $location = AnalyticsLocation::create(['country_code' => 'CA', 'region_code' => 'QC', 'region_name' => 'Quebec', 'city_name' => 'Montreal']);

        $view = AnalyticsPageView::create($this->visit() + [
            'page_key' => 'about', 'route_name' => 'apropos', 'path' => '/apropos', 'locale' => 'fr_CA', 'location_id' => $location->id,
        ]);

        $this->assertTrue($view->location->is($location));
        $this->assertSame(1, $location->pageViews()->count());
        $this->assertSame('Canada', $location->country_name);
    }

    public function test_a_place_is_stored_once_even_without_a_region_or_city(): void
    {
        AnalyticsLocation::create(['country_code' => 'FR']);

        $this->expectException(UniqueConstraintViolationException::class);
        AnalyticsLocation::create(['country_code' => 'FR']);
    }

    public function test_a_month_is_closed_once_and_its_breakdowns_go_with_it(): void
    {
        $month = AnalyticsMonth::create(['month' => '2026-11-01', 'page_views' => 120, 'visitor_days' => 90, 'closed_at' => now()]);
        $month->stats()->create(['dimension' => 'page', 'item' => 'about', 'label' => null, 'total' => 40, 'visitors' => 30]);

        $this->assertSame(3.0, $month->average_daily_visitors); // 90 visitor-days over 30 days

        $month->delete();
        $this->assertDatabaseCount('analytics_monthly_stats', 0);

        AnalyticsMonth::create(['month' => '2026-10-01', 'closed_at' => now()]);
        $this->expectException(UniqueConstraintViolationException::class);
        AnalyticsMonth::create(['month' => '2026-10-01', 'closed_at' => now()]);
    }
}
