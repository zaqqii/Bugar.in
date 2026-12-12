<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ParticipantProfileController extends Controller
{
    public function show(Request $request, $userId): JsonResponse|View
    {
        $community = Community::where('owner_id', Auth::id())->firstOrFail();
        $participantUser = User::findOrFail($userId);

        $participations = Participant::where('user_id', $participantUser->id)
            ->where(function ($query) use ($community) {
                $query->where(function ($q) use ($community) {
                    $q->where('participatable_type', Schedule::class)
                        ->whereIn('participatable_id', function ($sub) use ($community) {
                            $sub->select('id')
                                ->from('schedules')
                                ->where('community_id', $community->id);
                        });
                })->orWhere(function ($q) use ($community) {
                    $q->where('participatable_type', Event::class)
                        ->whereIn('participatable_id', function ($sub) use ($community) {
                            $sub->select('id')
                                ->from('events')
                                ->where('community_id', $community->id);
                        });
                });
            })
            ->orderBy('registered_at')
            ->orderBy('created_at')
            ->get();

        if ($participations->isEmpty()) {
            abort(403, 'Peserta tidak terdaftar pada jadwal atau event komunitas Anda.');
        }

        $firstParticipation = $participations->first();
        $joinedDate = $firstParticipation->registered_at
            ?? $firstParticipation->created_at
            ?? $participantUser->created_at;

        $avatar = $participantUser->avatar
            ?? $participantUser->profile_photo_path
            ?? null;

        $summary = [
            'total_participations' => $participations->count(),
            'attended' => $participations->where('status', 'attended')->count(),
            'no_show' => $participations->where('status', 'no_show')->count(),
            'registered' => $participations->where('status', 'registered')->count(),
        ];

        $profile = [
            'id' => $participantUser->id,
            'name' => $participantUser->name,
            'avatar' => $avatar,
            'joined_at' => optional($joinedDate)->toIso8601String(),
            'attendance_summary' => $summary,
        ];

        if ($request->expectsJson()) {
            return response()->json($profile);
        }

        return view('penyedia-komunitas.peserta.show', compact('profile'));
    }
}
