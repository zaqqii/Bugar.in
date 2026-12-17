<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserProfileDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_registration_and_edit_profile_save_gender_and_date_of_birth_for_admin_detail(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->post(route('auth.user.register.post'), [
            'nama' => 'Budi Santoso',
            'username' => 'budi_santoso',
            'email' => 'budi@example.com',
            'whatsapp' => '081234567890',
            'gender' => 'male',
            'date_of_birth' => '1998-05-14',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'terms' => 'on',
        ])->assertRedirect(route('auth.user.register'));

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame('male', $user->gender);
        $this->assertSame('1998-05-14', \Carbon\Carbon::parse($user->date_of_birth)->format('Y-m-d'));

        // Update via edit profile
        $this->actingAs($user)
            ->post(route('user.profile.update'), [
                '_method' => 'PUT',
                'name' => 'Budi Santoso',
                'username' => 'budi_santoso',
                'phone' => '081234567890',
                'gender' => 'female',
                'date_of_birth' => '1999-08-20',
                'bio' => 'Pelari pagi.',
                'preferences_submitted' => '1',
                'sports' => ['lari', 'futsal'],
                'fitness_level' => 'advanced',
                'weekly_target' => '5-6',
                'sparring_open' => '1',
            ])
            ->assertRedirect(route('user.profile.edit'));

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Informasi Profil')
            ->assertSee('Perempuan')
            ->assertSee('20')
            ->assertSee('advanced')
            ->assertSee('5-6 sesi/minggu')
            ->assertSee('Terbuka')
            ->assertSee('lari')
            ->assertSee('futsal');
    }

    public function test_google_complete_saves_gender_and_date_of_birth(): void
    {
        session([
            'google_auth_pending' => [
                'google_id' => 'google-uid-999',
                'email' => 'sari.google@example.com',
                'name' => 'Sari Google',
                'avatar' => null,
                'role' => 'user',
            ],
        ]);

        $this->post(route('auth.user.google-complete.post'), [
            'username' => 'sari_google',
            'whatsapp' => '081299988877',
            'gender' => 'female',
            'date_of_birth' => '2001-03-10',
            'terms' => 'on',
        ])->assertRedirect(route('user.onboarding.sports'));

        $user = User::where('email', 'sari.google@example.com')->firstOrFail();
        $this->assertSame('female', $user->gender);
        $this->assertSame('2001-03-10', \Carbon\Carbon::parse($user->date_of_birth)->format('Y-m-d'));
    }

    public function test_admin_detail_shows_provider_specific_community_info_and_real_revenue(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'community_owner', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $follower = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Surabaya Padel Club',
            'slug' => 'surabaya-padel-' . Str::random(5),
            'sport_category' => 'padel',
            'city' => 'Surabaya',
            'cover_image' => 'communities/covers/padel-banner.jpg',
            'verification_status' => 'verified',
            'verified_at' => now()->subDays(3),
            'is_active' => true,
            'is_public' => true,
        ]);

        CommunityMember::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $community->followers()->attach($follower->id);

        $event = Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Turnamen Padel',
            'slug' => 'turnamen-padel-' . Str::random(5),
            'type' => 'tournament',
            'event_date' => now()->addDays(5)->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'location' => 'Surabaya',
            'registration_fee' => 150000,
            'status' => 'published',
            'is_active' => true,
        ]);

        $participant = Participant::create([
            'user_id' => $member->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        $payment = new Payment();
        $payment->purpose = Payment::PURPOSE_EVENT_REGISTRATION;
        $payment->method = Payment::METHOD_VIRTUAL_ACCOUNT;
        $payment->status = Payment::STATUS_APPROVED;
        $payment->payer_id = $member->id;
        $payment->participant_id = $participant->id;
        $payment->community_id = $community->id;
        $payment->amount = 150000;
        $payment->save();

        $response = $this->actingAs($admin)->get(route('admin.users.show', $owner));

        $response->assertOk()
            ->assertSee('Informasi Profil Penyedia')
            ->assertDontSee('Level Kebugaran')
            ->assertDontSee('Target Mingguan')
            ->assertDontSee('Status Sparring')
            ->assertDontSee('Keanggotaan Komunitas')
            ->assertSee('Surabaya Padel Club')
            ->assertSee('communities/covers/padel-banner.jpg')
            ->assertSee('Terverifikasi')
            ->assertSee('150.000');
    }

    public function test_admin_user_detail_shows_level_points_and_streak_histories(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
            'total_points' => 250,
        ]);

        \App\Models\PointsHistory::create([
            'user_id' => $user->id,
            'points' => 50,
            'source' => 'attendance',
            'pointable_type' => \App\Models\Schedule::class,
            'pointable_id' => 1,
            'description' => 'Check-in Jadwal Lari Pagi',
            'balance_after' => 250,
        ]);

        $res = $this->actingAs($admin)->get(route('admin.users.show', $user));

        $res->assertOk()
            ->assertSee('Level 2')
            ->assertSee('250 PTS')
            ->assertSee('Weekly Streak')
            ->assertSee('Check-in Jadwal Lari Pagi')
            ->assertSee('Keanggotaan Komunitas');
    }
}
