<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\AnalyticsDocumentEvent;
use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudyAttachment;
use App\Models\StudySeries;
use App\Models\User;
use App\Support\Analytics\GeoLocation;
use App\Support\Analytics\GeoLocator;
use App\Support\Analytics\VisitorKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DocumentDownloadTest extends TestCase
{
    use RefreshDatabase;

    private const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';
    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    private BibleStudy $study;
    private StudyAttachment $pdf;
    private StudyAttachment $docx;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withHeaders(['User-Agent' => self::FIREFOX, 'Accept-Language' => 'fr-CA,fr;q=0.9,en;q=0.8', 'Sec-Fetch-Mode' => 'navigate']); // What a real browser sends
        config(['analytics.downloads_need_page_view' => false]); // Checked on its own in the "page seen first" tests below

        $book = BibleBook::create(['name_en' => 'John', 'abbreviation_en' => 'Jn', 'name_fr' => 'Jean', 'abbreviation_fr' => 'Jn', 'testament' => 'nt', 'chapters' => 21]);
        $series = StudySeries::create(['name_en' => "John's Gospel", 'name_fr' => "L'évangile de Jean", 'book_id' => $book->id]);
        $this->study = BibleStudy::create(['study_series_id' => $series->id, 'book_id' => $book->id, 'bible_passage' => '1:1-18', 'title_en' => 'The Word', 'title_fr' => 'La Parole']);

        $this->pdf = $this->attachment('question_sheet', 'jn_01.01-18.q.fr', 'pdf', 'fr_CA');
        $this->docx = $this->attachment('question_sheet', 'jn_01.01-18.q', 'docx', 'en_CA');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function attachment(string $type, string $filename, string $extension, string $locale = 'en_CA'): StudyAttachment
    {
        $attachment = $this->study->attachments()->create(compact('type', 'filename', 'extension', 'locale'));
        Storage::disk('local')->put($attachment->storage_path, 'file');

        return $attachment;
    }

    /**
     * What a browser does on a public page: loads it, then sends its view signal 3 seconds later (see PageTrackingTest).
     */
    private function seeAPage(string $uri = '/about'): void
    {
        preg_match('/data-view-token="([^"]+)"/', (string) $this->get($uri)->getContent(), $match);
        $this->travel(3)->seconds();
        $this->call('POST', route('analytics.view'), server: $this->transformHeadersToServerVars(['Content-Type' => 'text/plain']), content: html_entity_decode($match[1]));
    }

    public function test_page_seen_first_a_download_counts_only_after_a_counted_page_view_that_day(): void
    {
        config(['analytics.downloads_need_page_view' => true]);

        $this->get(route('attachments.show', $this->pdf))->assertOk(); // Straight to the file: still delivered, not counted
        $this->assertSame(0, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 0);

        $this->seeAPage();
        $this->get(route('attachments.show', $this->pdf))->assertOk(); // Same file right after: not held back as a repeat
        $this->assertSame(1, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 1);

        $this->withHeader('User-Agent', self::ANDROID)->get(route('attachments.show', $this->docx)); // Another visitor, no page seen
        $this->assertSame(0, $this->docx->fresh()->views);
    }

    public function test_page_seen_first_a_page_sent_but_not_seen_or_seen_yesterday_is_not_enough(): void
    {
        config(['analytics.downloads_need_page_view' => true]);
        Carbon::setTestNow(Carbon::parse('2026-11-27 20:00', 'America/Toronto'));

        $this->seeAPage();                                             // Seen yesterday: another day, another visitor key
        Carbon::setTestNow(Carbon::parse('2026-11-28 09:00', 'America/Toronto'));
        $this->get('/giving');                                         // Sent, but its signal never came back
        $this->get(route('attachments.show', $this->pdf))->assertOk();

        $this->assertSame(0, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 0);
    }

    public function test_page_seen_first_does_not_apply_to_the_counter_under_global_privacy_control(): void
    {
        config(['analytics.downloads_need_page_view' => true]);

        $this->withHeader('Sec-GPC', '1')->get(route('attachments.show', $this->pdf))->assertOk(); // No page views to look at

        $this->assertSame(1, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 0);
    }

    public function test_a_pdf_opened_in_a_tab_and_a_docx_saved_both_count_as_downloads(): void
    {
        $this->get(route('attachments.show', $this->pdf))->assertOk()->assertHeader('content-disposition', 'inline; filename=jn_01.01-18.q.fr.pdf');
        $this->get(route('attachments.show', $this->docx))->assertOk()->assertDownload('jn_01.01-18.q.docx');

        $this->assertSame(['download'], AnalyticsDocumentEvent::distinct()->pluck('event_type')->all());
        $this->assertSame(1, $this->pdf->fresh()->views);
        $this->assertSame(1, $this->docx->fresh()->views);

        $event = AnalyticsDocumentEvent::where('study_attachment_id', $this->pdf->id)->sole();
        $this->assertSame($this->study->id, $event->bible_study_id);
        $this->assertSame('jn_01.01-18.q.fr.pdf', $event->document_name);
        $this->assertSame('fr_CA', $event->document_locale);
        $this->assertSame('question_sheet', $event->document_type);
        $this->assertSame('pdf', $event->document_format);
        $this->assertSame('Jn 1:1-18', $event->study_label);
        $this->assertSame(['Firefox', 'Windows', 'desktop'], [$event->browser, $event->os, $event->device_type]);
        $this->assertFalse($event->is_authenticated);
        $this->assertNull($event->viewer_role);
    }

    public function test_the_same_visitor_opening_the_file_again_within_30_minutes_counts_once(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00', 'America/Toronto'));
        $this->get(route('attachments.show', $this->pdf))->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-11-28 10:20', 'America/Toronto')); // Refresh, retry, opened again
        $this->get(route('attachments.show', $this->pdf))->assertOk();

        $this->assertSame(1, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 1);

        Carbon::setTestNow(Carbon::parse('2026-11-28 10:31', 'America/Toronto')); // More than 30 minutes after the first
        $this->get(route('attachments.show', $this->pdf))->assertOk();

        $this->assertSame(2, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 2);
    }

    public function test_another_visitor_or_another_file_counts_separately(): void
    {
        $this->get(route('attachments.show', $this->pdf));
        $this->get(route('attachments.show', $this->docx));                                         // Another file
        $this->withHeader('User-Agent', self::ANDROID)->get(route('attachments.show', $this->pdf));   // Another visitor

        $this->assertSame(2, $this->pdf->fresh()->views);
        $this->assertSame(1, $this->docx->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 3);
    }

    public function test_later_pieces_of_a_pdf_are_not_counted_but_the_first_one_is(): void
    {
        $this->withHeader('Range', 'bytes=65536-131071')->get(route('attachments.show', $this->pdf));
        $this->assertSame(0, $this->pdf->fresh()->views);

        $this->withHeader('Range', 'bytes=0-65535')->get(route('attachments.show', $this->pdf));
        $this->assertSame(1, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 1);
    }

    public function test_bots_prefetches_and_head_requests_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
            ->get(route('attachments.show', $this->pdf))->assertOk(); // Still delivered
        $this->withHeaders(['User-Agent' => self::FIREFOX, 'Sec-Purpose' => 'prefetch'])->get(route('attachments.show', $this->pdf));
        $this->withHeader('Sec-Purpose', '')->head(route('attachments.show', $this->pdf));
        $this->withHeaders(['Sec-Fetch-Mode' => ''])->get(route('attachments.show', $this->pdf))->assertOk(); // A script posing as Firefox

        $this->assertSame(0, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 0);
    }

    public function test_admin_and_elder_previews_are_not_counted(): void
    {
        foreach ([Role::ADMIN, Role::ELDER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('attachments.show', $this->pdf))->assertOk();
        }

        $this->assertSame(0, $this->pdf->fresh()->views);
        $this->assertDatabaseCount('analytics_document_events', 0);
    }

    public function test_a_signed_in_member_keeps_only_their_role(): void
    {
        $lecture = $this->attachment('lecture', 'jn_01.01-18.lec', 'pdf');
        $member = User::factory()->create(['role' => Role::MEMBER]);

        $this->actingAs($member)->get(route('attachments.show', $lecture))->assertOk();

        $event = AnalyticsDocumentEvent::sole();
        $this->assertTrue($event->is_authenticated);
        $this->assertSame('member', $event->viewer_role);
        $this->assertSame('lecture', $event->document_type);
        $this->assertArrayNotHasKey('user_id', $event->getAttributes());
    }

    public function test_refused_and_missing_files_are_not_counted(): void
    {
        $lecture = $this->attachment('lecture', 'jn_01.01-18.lec', 'pdf');
        $missing = $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'gone', 'extension' => 'pdf']);

        $this->get(route('attachments.show', $lecture))->assertRedirect(route('connexion')); // Visitors log in first, on the login page of the default language (French)
        $this->actingAs(User::factory()->create(['role' => Role::GUEST]))->get(route('attachments.show', $lecture))->assertForbidden();
        $this->get(route('attachments.show', $missing))->assertNotFound();

        $this->assertDatabaseCount('analytics_document_events', 0);
        $this->assertSame(0, $lecture->fresh()->views);
    }

    public function test_global_privacy_control_or_analytics_off_leaves_no_row_but_the_counter_still_counts(): void
    {
        $this->withHeader('Sec-GPC', '1')->get(route('attachments.show', $this->pdf))->assertOk();

        config(['analytics.enabled' => false]);
        $this->withHeaders(['Sec-GPC' => '', 'User-Agent' => self::ANDROID])->get(route('attachments.show', $this->pdf))->assertOk();

        $this->assertDatabaseCount('analytics_document_events', 0);
        $this->assertSame(2, $this->pdf->fresh()->views);
    }

    public function test_the_place_is_kept_but_not_the_ip_address(): void
    {
        $this->app->instance(GeoLocator::class, new class implements GeoLocator {
            public function locate(string $ip): ?GeoLocation
            {
                return new GeoLocation('CA', 'QC', 'Quebec', 'Sherbrooke');
            }
        });

        $this->withServerVariables(['REMOTE_ADDR' => '132.210.1.1'])->get(route('attachments.show', $this->pdf));

        $event = AnalyticsDocumentEvent::with('location')->sole();
        $this->assertSame('Sherbrooke', $event->location->city_name);
        $this->assertStringNotContainsString('132.210.1.1', json_encode($event->getAttributes()));
    }

    public function test_a_failure_while_counting_still_delivers_the_file_and_counts_it(): void
    {
        $this->app->instance(VisitorKey::class, new class extends VisitorKey {
            public function salt(): string
            {
                throw new RuntimeException('Analytics is broken');
            }
        });

        $this->get(route('attachments.show', $this->pdf))->assertOk();

        $this->assertDatabaseCount('analytics_document_events', 0);
        $this->assertSame(1, $this->pdf->fresh()->views); // As before analytics
    }

    public function test_the_history_stays_readable_once_the_file_is_deleted(): void
    {
        $this->get(route('attachments.show', $this->pdf));

        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]))
            ->delete(route('attachments.destroy', $this->pdf))
            ->assertRedirect();

        $event = AnalyticsDocumentEvent::sole();
        $this->assertNull($event->study_attachment_id);
        $this->assertSame($this->study->id, $event->bible_study_id);
        $this->assertSame('jn_01.01-18.q.fr.pdf', $event->document_name);
    }
}
