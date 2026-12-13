<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventPaymentCapacityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makePaidEvent(int $capacity = 1, float $fee = 50000): array
    {
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Lari ' . Str::random(5),
            'slug' => 'komunitas-lari-' . Str::random(6),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
            'payment_bank' => 'BCA',
            'payment_account' => '1234567890',
            'payment_account_name' => 'Komunitas Lari',
        ]);

        $event = Event::create([
            'community_id' => $community->id,
            'title' => 'Event Berbayar ' . Str::random(5),
            'slug' => 'event-berbayar-' . Str::random(6),
            'type' => 'fun_match',
            'event_date' => now()->addDays(10)->toDateString(),
            'registration_close_at' => now()->addDays(9)->toDateString(),
            'start_time' => '07:00',
            'location' => 'GBK',
            'capacity' => $capacity,
            'registration_fee' => $fee,
            'payment_category' => 'bank',
            'payment_method' => 'BCA',
            'payment_account' => '1234567890',
            'payment_account_name' => 'Komunitas Lari',
            'status' => 'published',
            'is_active' => true,
            'participants_count' => 0,
        ]);

        return [$owner, $community, $event];
    }

    private function uploadProofFor(User $user, Participant $participant, Payment $payment): void
    {
        Storage::fake('r2_private');
        $file = UploadedFile::fake()->image('bukti.jpg');

        app(PaymentService::class)->submitProof($payment, $file, [
            'sender_name' => $user->name,
            'transferred_at' => now()->format('Y-m-d H:i:s'),
        ], $user);
    }

    public function test_1_event_penuh_menolak_pendaftar_baru(): void
    {
        [, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        Participant::create([
            'user_id' => $user1->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);
        $event->syncParticipantsCount();

        $this->actingAs($user2)
            ->post(route('user.events.join', $event))
            ->assertSessionHas('error', 'Slot sudah terpenuhi.');

        $this->assertSame(1, $event->fresh()->participants_count);
    }

    public function test_2_peserta_waiting_payment_menahan_slot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user1)->post(route('user.events.join', $event))->assertSessionHas('success');
        $this->assertSame(1, $event->fresh()->participants_count);

        $response = $this->actingAs($user2)->post(route('user.events.join', $event));
        $response->assertSessionHas('error');
        $this->assertStringNotContainsString('Slot sudah terpenuhi.', session('error'));
    }

    public function test_3_dan_4_kedaluwarsa_tanpa_bukti_melepaskan_slot_tepat_satu_kali_dan_sinkronkan_participants_count(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user1)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant1 = Participant::where('user_id', $user1->id)->firstOrFail();
        $payment1 = Payment::where('participant_id', $participant1->id)->firstOrFail();

        $this->assertSame(1, $event->fresh()->participants_count);

        // Lewati tenggat 24 jam tanpa unggah bukti
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:01'));

        $service = app(PaymentService::class);
        $service->expireIfDue($payment1);
        $firstCancelledAt = $participant1->fresh()->cancelled_at;

        // Panggil ulang expireIfDue — harus idempoten (tidak mengubah cancelled_at lagi)
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:05:00'));
        $service->expireIfDue($payment1);

        $this->assertSame(Payment::STATUS_EXPIRED, $payment1->fresh()->status);
        $this->assertSame('cancelled', $participant1->fresh()->status);
        $this->assertTrue($firstCancelledAt->equalTo($participant1->fresh()->cancelled_at));
        $this->assertSame(0, $event->fresh()->participants_count);

        // User2 sekarang bisa mendaftar ke slot yang sudah dilepas
        $this->actingAs($user2)->post(route('user.events.join', $event))->assertSessionHas('success');
        $this->assertSame(1, $event->fresh()->participants_count);
    }

    public function test_5_dan_7_bukti_diunggah_sebelum_tenggat_mempertahankan_slot_selama_sla_24_jam_dari_waktu_unggah(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user1)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant1 = Participant::where('user_id', $user1->id)->firstOrFail();
        $payment1 = Payment::where('participant_id', $participant1->id)->firstOrFail();

        // Unggah bukti 20 jam setelah daftar (masih sebelum tenggat 24 jam awal)
        Carbon::setTestNow(Carbon::parse('2026-12-10 06:00:00'));
        $this->uploadProofFor($user1, $participant1, $payment1);

        // Pada jam ke-26 sejak daftar (6 jam sejak unggah bukti -> melewati tenggat awal, tapi masih dalam SLA 24 jam sejak unggah)
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00'));
        app(PaymentService::class)->expireIfDue($payment1->fresh());

        $this->assertSame('waiting_payment', $participant1->fresh()->status);
        $this->assertSame(Payment::STATUS_PROOF_UPLOADED, $payment1->fresh()->status);
        $this->assertSame(1, $event->fresh()->participants_count);

        // Pendaftar lain masih tertolak karena slot dipertahankan selama SLA
        $this->actingAs($user2)->post(route('user.events.join', $event))->assertSessionHas('error');
    }

    public function test_6_bukti_diunggah_setelah_tenggat_ditolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [, , $event] = $this->makePaidEvent(1);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant = Participant::where('user_id', $user->id)->firstOrFail();

        // Lewati tenggat 24 jam
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:01'));

        Storage::fake('r2_private');
        $response = $this->actingAs($user)->post(route('user.payments.store', $participant), [
            'proof' => UploadedFile::fake()->image('bukti.jpg'),
            'sender_name' => $user->name,
            'transferred_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $response->assertSessionHasErrors('payment');
        $this->assertSame('cancelled', $participant->fresh()->status);
        $this->assertSame(0, $event->fresh()->participants_count);
    }

    public function test_8_sla_yang_sudah_habis_melepaskan_slot_tepat_satu_kali(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user1)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant1 = Participant::where('user_id', $user1->id)->firstOrFail();
        $payment1 = Payment::where('participant_id', $participant1->id)->firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:00'));
        $this->uploadProofFor($user1, $participant1, $payment1);

        // Lewati SLA 24 jam sejak proof_uploaded_at (2026-12-10 12:00:00)
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:01'));
        app(PaymentService::class)->expireIfDue($payment1->fresh());
        $cancelledAt = $participant1->fresh()->cancelled_at;

        // Evaluasi kedua tidak melepaskan ulang
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:10:00'));
        app(PaymentService::class)->expireIfDue($payment1->fresh());

        $this->assertSame('cancelled', $participant1->fresh()->status);
        $this->assertSame(Payment::STATUS_PROOF_UPLOADED, $payment1->fresh()->status);
        $this->assertTrue($cancelledAt->equalTo($participant1->fresh()->cancelled_at));
        $this->assertSame(0, $event->fresh()->participants_count);

        // User2 dapat mengambil slot
        $this->actingAs($user2)->post(route('user.events.join', $event))->assertSessionHas('success');
        $this->assertSame(1, $event->fresh()->participants_count);
    }

    public function test_9_persetujuan_dalam_sla_berhasil(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, , $event] = $this->makePaidEvent(1);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant = Participant::where('user_id', $user->id)->firstOrFail();
        $payment = Payment::where('participant_id', $participant->id)->firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:00'));
        $this->uploadProofFor($user, $participant, $payment);

        Carbon::setTestNow(Carbon::parse('2026-12-10 11:00:00'));
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.pembayaran.approve', $payment))
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_APPROVED, $payment->fresh()->status);
        $this->assertSame('registered', $participant->fresh()->status);
        $this->assertSame(1, $event->fresh()->participants_count);
    }

    public function test_10_dan_11_persetujuan_setelah_sla_memeriksa_kapasitas_terbaru(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [$owner, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user1)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant1 = Participant::where('user_id', $user1->id)->firstOrFail();
        $payment1 = Payment::where('participant_id', $participant1->id)->firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-12-09 12:00:00'));
        $this->uploadProofFor($user1, $participant1, $payment1);

        // Lewati SLA 24 jam -> kuota masih kosong, penyedia tetap bisa menyetujui
        Carbon::setTestNow(Carbon::parse('2026-12-10 13:00:00'));
        app(PaymentService::class)->expireIfDue($payment1->fresh());
        $this->assertSame('cancelled', $participant1->fresh()->status);

        // Kasus A: user2 belum mendaftar (kuota tersedia) -> approve berhasil
        $approved = app(PaymentService::class)->approve($payment1->fresh(), $owner);
        $this->assertSame(Payment::STATUS_APPROVED, $approved->status);
        $this->assertSame('registered', $participant1->fresh()->status);
        $this->assertSame(1, $event->fresh()->participants_count);

        // Kasus B: buat event baru kapasitas 1, SLA habis, user lain isi kuota -> approve ditolak "Kuota penuh."
        [$owner2, , $event2] = $this->makePaidEvent(1);
        $u1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $u2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00:00'));
        $this->actingAs($u1)->post(route('user.events.join', $event2))->assertSessionHas('success');
        $p1 = Participant::where('user_id', $u1->id)->where('participatable_id', $event2->id)->firstOrFail();
        $pay1 = Payment::where('participant_id', $p1->id)->firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-12-11 11:00:00'));
        $this->uploadProofFor($u1, $p1, $pay1);

        // Lewati SLA -> u2 mendaftar dan mengisi slot
        Carbon::setTestNow(Carbon::parse('2026-12-12 12:00:00'));
        $this->actingAs($u2)->post(route('user.events.join', $event2))->assertSessionHas('success');

        $this->actingAs($owner2)
            ->post(route('penyedia-komunitas.pembayaran.approve', $pay1))
            ->assertSessionHasErrors('payment');

        $this->assertSame(Payment::STATUS_PROOF_UPLOADED, $pay1->fresh()->status);
        $this->assertSame('cancelled', $p1->fresh()->status);
        $this->assertSame(1, $event2->fresh()->participants_count);
    }

    public function test_12_penolakan_bukti_melepaskan_slot(): void
    {
        [$owner, , $event] = $this->makePaidEvent(1);
        $user1 = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $user2 = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user1)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant1 = Participant::where('user_id', $user1->id)->firstOrFail();
        $payment1 = Payment::where('participant_id', $participant1->id)->firstOrFail();

        $this->uploadProofFor($user1, $participant1, $payment1);

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.pembayaran.reject', $payment1), [
                'reason' => 'Nominal transfer pada bukti tidak sesuai.',
            ])
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_REJECTED, $payment1->fresh()->status);
        $this->assertSame('cancelled', $participant1->fresh()->status);
        $this->assertSame(0, $event->fresh()->participants_count);

        // User2 sekarang dapat mengambil slot
        $this->actingAs($user2)->post(route('user.events.join', $event))->assertSessionHas('success');
        $this->assertSame(1, $event->fresh()->participants_count);
    }

    public function test_13_persetujuan_ganda_idempoten_tidak_mengubah_data_atau_kapasitas_dua_kali(): void
    {
        [$owner, , $event] = $this->makePaidEvent(2);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant = Participant::where('user_id', $user->id)->firstOrFail();
        $payment = Payment::where('participant_id', $participant->id)->firstOrFail();

        $this->uploadProofFor($user, $participant, $payment);

        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.pembayaran.approve', $payment))
            ->assertSessionHas('success');

        $firstReviewedAt = $payment->fresh()->reviewed_at;

        Carbon::setTestNow(now()->addMinutes(5));
        $this->actingAs($owner)
            ->post(route('penyedia-komunitas.pembayaran.approve', $payment))
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_APPROVED, $payment->fresh()->status);
        $this->assertSame('registered', $participant->fresh()->status);
        $this->assertSame(1, $event->fresh()->participants_count);
        $this->assertTrue($firstReviewedAt->equalTo($payment->fresh()->reviewed_at));
    }

    public function test_14_tidak_ada_jalur_alternatif_melewati_payment_service_untuk_event_berbayar(): void
    {
        [, , $event] = $this->makePaidEvent(2);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');

        $participant = Participant::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('waiting_payment', $participant->status);
        $this->assertDatabaseHas('payments', [
            'participant_id' => $participant->id,
            'purpose' => Payment::PURPOSE_EVENT_REGISTRATION,
            'status' => Payment::STATUS_AWAITING_PROOF,
        ]);
    }

    public function test_15_peserta_lain_tidak_dapat_melihat_atau_mengakses_bukti_pembayaran_orang_lain(): void
    {
        [, , $event] = $this->makePaidEvent(2);
        $payer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($payer)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant = Participant::where('user_id', $payer->id)->firstOrFail();
        $payment = Payment::where('participant_id', $participant->id)->firstOrFail();

        $this->uploadProofFor($payer, $participant, $payment);

        $this->actingAs($otherUser)
            ->get(route('payments.proof', $payment))
            ->assertForbidden();

        $this->actingAs($otherUser)
            ->get(route('user.payments.show', $participant))
            ->assertNotFound();
    }

    public function test_16_payment_berhasil_dibuat_participant_dan_payment_tersimpan_konsisten(): void
    {
        [, , $event] = $this->makePaidEvent(2);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');

        $participant = Participant::where('user_id', $user->id)
            ->where('participatable_type', Event::class)
            ->where('participatable_id', $event->id)
            ->first();

        $this->assertNotNull($participant);
        $this->assertSame('waiting_payment', $participant->status);
        $this->assertSame(1, $event->fresh()->participants_count);

        $payment = Payment::where('participant_id', $participant->id)
            ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
            ->first();

        $this->assertNotNull($payment);
        $this->assertSame(Payment::STATUS_AWAITING_PROOF, $payment->status);
        $this->assertNotNull($payment->expires_at);
    }

    public function test_17_dan_18_payment_gagal_dibuat_membatalkan_participant_dan_tidak_mengubah_participants_count(): void
    {
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);
        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Tanpa Rekening ' . Str::random(4),
            'slug' => 'komunitas-tanpa-rek-' . Str::random(5),
            'sport_category' => 'lari',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);
        $event = Event::create([
            'community_id' => $community->id,
            'title' => 'Event Tanpa Tujuan Bayar',
            'slug' => 'event-tanpa-bayar-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => now()->addDays(10)->toDateString(),
            'registration_close_at' => now()->addDays(9)->toDateString(),
            'start_time' => '07:00',
            'location' => 'GBK',
            'capacity' => 5,
            'registration_fee' => 50000,
            'payment_category' => 'bank',
            'status' => 'published',
            'is_active' => true,
            'participants_count' => 0,
        ]);

        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)
            ->post(route('user.events.join', $event))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('participants', [
            'user_id' => $user->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
        ]);
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, $event->fresh()->participants_count);
    }

    public function test_19_pendaftaran_ulang_setelah_expired_tetap_bekerja(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        [, , $event] = $this->makePaidEvent(1);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');
        $participant = Participant::where('user_id', $user->id)->firstOrFail();
        $firstPayment = Payment::where('participant_id', $participant->id)->firstOrFail();

        // Lewati tenggat 24 jam
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:01'));
        app(PaymentService::class)->expireIfDue($firstPayment);

        $this->assertSame(Payment::STATUS_EXPIRED, $firstPayment->fresh()->status);
        $this->assertSame('cancelled', $participant->fresh()->status);
        $this->assertSame(0, $event->fresh()->participants_count);

        // Daftar ulang pada event yang sama
        Carbon::setTestNow(Carbon::parse('2026-12-10 11:00:00'));
        $this->actingAs($user)->post(route('user.events.join', $event))->assertSessionHas('success');

        $participant->refresh();
        $latestPayment = Payment::where('participant_id', $participant->id)->latest('id')->firstOrFail();

        $this->assertSame('waiting_payment', $participant->status);
        $this->assertNotSame($firstPayment->id, $latestPayment->id);
        $this->assertSame(Payment::STATUS_AWAITING_PROOF, $latestPayment->status);
        $this->assertSame(1, $event->fresh()->participants_count);
    }
}
