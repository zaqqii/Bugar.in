<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $query = Event::with(['community:id,name,slug,city'])
            ->withCount('participants');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%")
                  ->orWhereHas('community', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        $events = $query->latest('event_date')->latest()->paginate(10)->withQueryString();

        $stats = [
            'total' => Event::count(),
            'active' => Event::whereIn('status', ['published', 'ongoing'])->count(),
            'completed' => Event::where('status', 'completed')->count(),
            'paid' => Event::where('registration_fee', '>', 0)->count(),
        ];

        $types = Event::query()
            ->whereNotNull('type')
            ->where('type', '!=', '')
            ->distinct()
            ->pluck('type');

        return view('admin.events.index', compact('events', 'stats', 'types'));
    }

    public function show(Event $event)
    {
        $event->load(['community.owner:id,name,email,phone']);

        $participants = $event->participants()
            ->with(['user:id,name,email,phone'])
            ->latest()
            ->paginate(10);

        $participantStats = [
            'total' => $event->participants()->count(),
            'active' => $event->participants()->whereIn('status', ['registered', 'waiting_payment', 'attended'])->count(),
            'attended' => $event->participants()->where('status', 'attended')->count(),
            'waiting_payment' => $event->participants()->where('status', 'waiting_payment')->count(),
        ];

        return view('admin.events.show', compact('event', 'participants', 'participantStats'));
    }
}
