<?php

namespace Tests\Feature;

use App\Enums\InquiryType;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\User;
use App\Notifications\InquiryReceived;
use App\Notifications\InquirySubmitted;
use App\Support\Analytics\GeoLocation;
use App\Support\Analytics\GeoLocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class InquiryLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en_CA');
        Notification::fake();
        config(['mail.inquiries_address' => 'church@example.com']);

        // Sherbrooke for the University of Sherbrooke's network, nothing for other addresses
        $this->app->instance(GeoLocator::class, new class implements GeoLocator {
            public function locate(string $ip): ?GeoLocation
            {
                return str_starts_with($ip, '132.210.') ? new GeoLocation('CA', 'QC', 'Quebec', 'Sherbrooke') : null;
            }
        });
    }

    private function submit(string $ip)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withCookie('locale', 'en_CA')
            ->withSession(['contact_form_rendered_at' => now()->timestamp - 10])
            ->post(route('contact.store'), [
                'name' => 'Marie Tremblay',
                'email' => 'marie@example.com',
                'inquiring_about' => InquiryType::WORSHIP->value,
                'message' => 'Hello',
            ]);
    }

    public function test_the_approximate_place_is_saved_but_not_the_ip_address(): void
    {
        $this->submit('132.210.1.1')->assertSessionHas('status');

        $inquiry = Inquiry::with('location')->sole();
        $this->assertSame('Sherbrooke, Quebec, Canada', $inquiry->location->place_label);
        $this->assertStringNotContainsString('132.210.1.1', json_encode($inquiry->getAttributes()));
    }

    public function test_the_church_email_says_where_it_came_from_and_the_visitor_confirmation_does_not(): void
    {
        $this->submit('132.210.1.1');

        $line = 'Approximate location: Sherbrooke, Quebec, Canada (estimated from the IP address)';

        Notification::assertSentOnDemand(InquirySubmitted::class,
            fn (InquirySubmitted $notification, $channels, AnonymousNotifiable $notifiable) => in_array($line, $notification->toMail($notifiable)->introLines));

        Notification::assertSentOnDemand(InquiryReceived::class,
            fn (InquiryReceived $notification, $channels, AnonymousNotifiable $notifiable) => !str_contains((string) $notification->toMail($notifiable)->render(), 'Sherbrooke'));
    }

    public function test_unknown_and_private_addresses_have_no_place_and_no_email_line(): void
    {
        $this->submit('203.0.113.10'); // Not found
        $this->submit('192.168.1.20'); // Private network

        $this->assertSame([null, null], Inquiry::pluck('location_id')->all());

        Notification::assertSentOnDemand(InquirySubmitted::class,
            fn (InquirySubmitted $notification, $channels, AnonymousNotifiable $notifiable) => collect($notification->toMail($notifiable)->introLines)
                ->doesntContain(fn ($line) => str_starts_with($line, 'Approximate location')));
    }

    public function test_a_failing_lookup_still_saves_and_sends_the_message(): void
    {
        $this->app->instance(GeoLocator::class, new class implements GeoLocator {
            public function locate(string $ip): ?GeoLocation
            {
                throw new RuntimeException('Lookup failed');
            }
        });

        $this->submit('132.210.1.1')->assertSessionHas('status');

        $this->assertNull(Inquiry::sole()->location_id);
        Notification::assertSentOnDemandTimes(InquirySubmitted::class, 1);
    }

    public function test_manage_inquiries_shows_the_place(): void
    {
        $this->submit('132.210.1.1');
        Inquiry::create(['name' => 'Older', 'email' => 'older@example.com', 'inquiry' => InquiryType::OTHER, 'message' => 'Before locations']);

        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]))
            ->withCookie('locale', 'en_CA')
            ->get('/manage-inquiries')
            ->assertOk()
            ->assertSee('Sherbrooke, Quebec, Canada (approx.)')
            ->assertSee('Older'); // Messages without a place still show
    }

    public function test_the_privacy_policy_mentions_it(): void
    {
        $this->withCookie('locale', 'en_CA')->get('/confidentiality')->assertSee('the approximate place it was sent from');
        $this->withCookie('locale', 'fr_CA')->get('/confidentialite')->assertSee('le lieu approximatif d', false);
    }
}
