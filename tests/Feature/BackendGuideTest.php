<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Review;
use App\Models\User;
use App\Notifications\AppointmentConfirmed;
use App\Notifications\AppointmentReminder;
use App\Notifications\NewContactMessage;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackendGuideTest extends TestCase
{
    use RefreshDatabase;

    private User $patient;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2026-11-26 10:00:00'); // a Thursday
        $this->seed(CatalogueSeeder::class);
        $this->patient = User::factory()->create(['name' => 'Sarah Miller']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function booking(array $overrides = []): array
    {
        return [
            'doctor_id' => 1, 'service_id' => 2,
            'doctor' => 'Dr. Cris Waxon', 'service' => 'Teeth Whitening',
            'price' => 1, 'date' => '2026-12-02', 'time' => '10:00',
            'status' => 'upcoming', 'payment_status' => 'pay_in_person',
            ...$overrides,
        ];
    }

    public function test_public_catalogue(): void
    {
        $this->getJson('/api/services')->assertOk()->assertJsonCount(5)
            ->assertJsonFragment(['slug' => 'whitening', 'price' => 300, 'icon_url' => '/images/services-icon-2.png']);
        $this->getJson('/api/doctors')->assertOk()->assertJsonCount(3)
            ->assertJsonFragment(['id' => 1, 'name' => 'Dr. Cris Waxon', 'image_url' => '/images/doctor-1.jpg']);
    }

    public function test_availability_and_double_booking(): void
    {
        $this->getJson('/api/availability?doctor_id=1&date=2026-12-02')->assertOk()
            ->assertJson(['closed' => false, 'booked' => []])
            ->assertJsonPath('slots', ['09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '14:00', '14:30', '15:00', '15:30', '16:00']);

        Sanctum::actingAs($this->patient);
        $this->postJson('/api/appointments', $this->booking())->assertOk();
        $this->assertSame(300, Appointment::first()->price); // server price, not the client's 1
        Notification::assertSentTo($this->patient, AppointmentConfirmed::class);

        $this->postJson('/api/appointments', $this->booking())->assertStatus(422)->assertJsonValidationErrors('time');
        $this->getJson('/api/availability?doctor_id=1&date=2026-12-02')->assertJsonPath('booked', ['10:00']);

        // Sunday closed, off-grid time rejected, past date rejected
        $this->getJson('/api/availability?doctor_id=1&date=2026-11-29')->assertJson(['closed' => true, 'slots' => []]);
        $this->postJson('/api/appointments', $this->booking(['date' => '2026-11-29']))->assertJsonValidationErrors('date');
        $this->postJson('/api/appointments', $this->booking(['time' => '13:00']))->assertJsonValidationErrors('time');
        $this->postJson('/api/appointments', $this->booking(['date' => '2026-11-20']))->assertJsonValidationErrors('date');

        // Day off
        Doctor::find(1)->update(['days_off' => ['2026-12-03']]);
        $this->getJson('/api/availability?doctor_id=1&date=2026-12-03')->assertJson(['closed' => true]);
    }

    public function test_cancel_reschedule_and_review(): void
    {
        Sanctum::actingAs($this->patient);
        $this->postJson('/api/appointments', $this->booking())->assertOk();
        $appt = Appointment::first();

        $this->patchJson("/api/appointments/{$appt->id}/reschedule", ['date' => '2026-12-02', 'time' => '11:00'])
            ->assertOk()->assertJsonPath('time', '11:00');

        // Someone else takes 10:00 now that it's free
        $this->postJson('/api/appointments', $this->booking())->assertOk();
        $this->patchJson("/api/appointments/{$appt->id}/reschedule", ['date' => '2026-12-02', 'time' => '10:00'])
            ->assertJsonValidationErrors('time');

        $this->patchJson("/api/appointments/{$appt->id}/cancel", ['reason' => 'Travel'])
            ->assertOk()->assertJson(['status' => 'cancelled', 'cancel_reason' => 'Travel']);
        $this->assertNull($appt->fresh()->slot_key);

        // Less than 24h away -> 422
        $soon = Appointment::create([...$this->booking(['date' => '2026-11-26', 'time' => '16:00']), 'user_id' => $this->patient->id]);
        $this->patchJson("/api/appointments/{$soon->id}/cancel")->assertJsonValidationErrors('status');

        // Review: only once completed, only once
        $this->postJson("/api/appointments/{$soon->id}/review", ['rating' => 5, 'comment' => 'Great'])->assertJsonValidationErrors('rating');
        $soon->update(['status' => 'completed']);
        $this->postJson("/api/appointments/{$soon->id}/review", ['rating' => 5, 'comment' => 'Great'])->assertCreated()->assertJson(['approved' => false]);
        $this->postJson("/api/appointments/{$soon->id}/review", ['rating' => 5, 'comment' => 'Again'])->assertStatus(422);

        $this->getJson('/api/user-appointments')->assertOk()->assertJsonFragment(['comment' => 'Great']);

        // Another user can't touch it
        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("/api/appointments/{$soon->id}/cancel")->assertForbidden();
    }

    public function test_reviews_moderation_and_public_privacy(): void
    {
        $appt = Appointment::create([...$this->booking(['status' => 'completed']), 'user_id' => $this->patient->id]);
        $review = Review::create(['user_id' => $this->patient->id, 'appointment_id' => $appt->id, 'rating' => 5, 'comment' => 'Lovely']);

        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/reviews?status=pending')->assertOk()->assertJsonPath('total', 1);
        $this->patchJson("/api/admin/reviews/{$review->id}", ['approved' => true])->assertOk();

        $this->getJson('/api/reviews?limit=6')->assertOk()
            ->assertJsonPath('0.user.name', 'Sarah M.')
            ->assertJsonPath('0.service', 'Teeth Whitening');
    }

    public function test_contact_form_and_inbox(): void
    {
        $this->postJson('/api/contact', ['name' => 'A', 'email' => 'a@b.co', 'message' => 'short'])->assertJsonValidationErrors('message');
        $this->postJson('/api/contact', ['name' => 'Ali', 'email' => 'a@b.co', 'message' => 'Hello, I need an appointment.'])->assertCreated();
        Notification::assertSentOnDemand(NewContactMessage::class);

        Sanctum::actingAs($this->admin);
        $id = $this->getJson('/api/admin/contact-messages?status=unread')->assertJsonPath('total', 1)->json('data.0.id');
        $this->patchJson("/api/admin/contact-messages/{$id}", ['read' => true])->assertOk();
        $this->getJson('/api/admin/contact-messages?status=unread')->assertJsonPath('total', 0);
    }

    public function test_appointment_routes_are_locked_down(): void
    {
        $mine = Appointment::create([...$this->booking(), 'user_id' => $this->patient->id]);
        $other = User::factory()->create();

        // Guests see nothing
        $this->getJson('/api/appointments')->assertUnauthorized();
        $this->getJson("/api/appointments/{$mine->id}")->assertUnauthorized();
        $this->postJson('/api/create-payment-intent', ['amount' => 30000])->assertUnauthorized();

        // Another patient sees only their own list and can't open mine
        Sanctum::actingAs($other);
        $this->getJson('/api/appointments')->assertOk()->assertJsonCount(0);
        $this->getJson("/api/appointments/{$mine->id}")->assertForbidden();
        $this->deleteJson("/api/appointments/{$mine->id}")->assertForbidden();

        Sanctum::actingAs($this->patient);
        $this->getJson('/api/appointments')->assertOk()->assertJsonCount(1);
        $this->getJson("/api/appointments/{$mine->id}")->assertOk();
        $this->putJson("/api/appointments/{$mine->id}", [])->assertStatus(405);

        // Client can't set status / payment state
        $this->postJson('/api/appointments', $this->booking(['time' => '11:00', 'status' => 'completed', 'payment_status' => 'paid']))->assertOk();
        $created = Appointment::latest('id')->first();
        $this->assertSame(['upcoming', 'pay_in_person'], [$created->status, $created->payment_status]);

        // Only cancelled appointments can be deleted
        $this->deleteJson("/api/appointments/{$mine->id}")->assertJsonValidationErrors('status');
        $mine->update(['status' => 'cancelled']);
        $this->deleteJson("/api/appointments/{$mine->id}")->assertOk();

        // Legacy intent only accepts real service prices
        $this->postJson('/api/create-payment-intent', ['amount' => 1])->assertJsonValidationErrors('amount');
    }

    public function test_admin_routes_are_protected(): void
    {
        Sanctum::actingAs($this->patient);
        foreach (['/api/admin/stats', '/api/admin/users', '/api/admin/appointments', '/api/admin/doctors', '/api/admin/contact-messages'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_admin_catalogue_stats_calendar_and_patient_file(): void
    {
        Sanctum::actingAs($this->admin);

        $this->post('/api/admin/doctors', [
            'name' => 'Dr. New', 'speciality' => 'Surgeon', 'active' => '1',
            'working_hours' => json_encode(['mon' => [['09:00', '10:00']]]), 'days_off' => '[]',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post('/api/admin/services/2', [
            '_method' => 'PUT', 'name' => 'Teeth Whitening', 'slug' => 'whitening', 'price' => 350,
            'active' => '1', 'icon' => 'http://old-url.png',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('price', 350);
        $this->getJson('/api/services')->assertJsonFragment(['price' => 350]);

        $appt = Appointment::create([...$this->booking(['date' => '2026-11-26', 'time' => '14:00', 'payment_status' => 'paid', 'price' => 300]), 'user_id' => $this->patient->id]);
        Appointment::create([...$this->booking(['date' => '2026-11-27', 'time' => '10:00']), 'user_id' => $this->patient->id]);

        $stats = $this->getJson('/api/admin/stats')->assertOk()->json();
        $this->assertSame(1, $stats['today_appointments']);
        $this->assertSame(300, $stats['month_revenue']);
        $this->assertCount(30, $stats['appointments_by_day']);
        $this->assertCount(6, $stats['revenue_by_month']);

        $this->getJson('/api/admin/appointments/calendar?from=2026-11-23&to=2026-11-29&doctor_id=1')->assertOk()->assertJsonCount(2);

        // Drag onto a taken slot -> 422; onto a free one -> OK + email
        $this->putJson("/api/admin/appointments/{$appt->id}", ['date' => '2026-11-27', 'time' => '10:00'])->assertJsonValidationErrors('time');
        $this->putJson("/api/admin/appointments/{$appt->id}", ['date' => '2026-11-27', 'time' => '17:00', 'doctor_id' => 2])
            ->assertOk()->assertJson(['doctor' => 'Dr. Tayler Smith', 'time' => '17:00']);
        $this->putJson("/api/admin/appointments/{$appt->id}", ['status' => 'completed'])->assertOk();

        $noteId = $this->postJson("/api/admin/users/{$this->patient->id}/notes", ['body' => 'Allergic to penicillin'])
            ->assertCreated()->assertJsonPath('author.id', $this->admin->id)->json('id');
        $this->getJson("/api/admin/users/{$this->patient->id}")->assertOk()
            ->assertJsonCount(2, 'appointments')->assertJsonPath('notes.0.body', 'Allergic to penicillin');
        $this->deleteJson("/api/admin/notes/{$noteId}")->assertNoContent();
    }

    public function test_notification_preferences_and_reminders(): void
    {
        Sanctum::actingAs($this->patient);
        $this->getJson('/api/user/notification-preferences')->assertExactJson(['email_reminders' => true, 'whatsapp_reminders' => false]);
        $this->putJson('/api/user/notification-preferences', ['email_reminders' => false, 'whatsapp_reminders' => true])
            ->assertExactJson(['email_reminders' => false, 'whatsapp_reminders' => true]);
        $this->putJson('/api/user/notification-preferences', ['email_reminders' => true])
            ->assertExactJson(['email_reminders' => true, 'whatsapp_reminders' => true]);

        $tomorrow = Appointment::create([...$this->booking(['date' => '2026-11-27', 'time' => '10:00']), 'user_id' => $this->patient->id]);
        Appointment::create([...$this->booking(['date' => '2026-11-28', 'time' => '10:00']), 'user_id' => $this->patient->id]);

        $this->artisan('appointments:remind')->assertSuccessful();
        Notification::assertSentToTimes($this->patient, AppointmentReminder::class, 1);
        $this->assertNotNull($tomorrow->fresh()->reminded_at);

        $this->artisan('appointments:remind');
        Notification::assertSentToTimes($this->patient, AppointmentReminder::class, 1);
    }

    public function test_stripe_webhook(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $appt = Appointment::create([...$this->booking(['status' => 'pending', 'payment_status' => 'pending']), 'user_id' => $this->patient->id, 'payment_intent_id' => 'pi_123']);

        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_123', 'object' => 'payment_intent']]]);
        $t = time();
        $sig = "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", 'whsec_test');

        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 'bad', 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

        $this->assertSame(['paid', 'upcoming'], [$appt->fresh()->payment_status, $appt->fresh()->status]);
        Notification::assertSentTo($this->patient, AppointmentConfirmed::class);
    }
}
