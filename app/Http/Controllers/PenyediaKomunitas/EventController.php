<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Exceptions\CheckinException;
use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\UserAnnouncement;
use App\Services\AttendanceService;
use App\Services\AuditLogger;
use App\Services\PaymentService;
use App\Services\UserLevelService;
use App\Support\NotificationType;
use App\Support\ProviderActivityOverlap;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $community = Community::where('owner_id', $user->id)->first();

        if (!$community) {
            return view('penyedia-komunitas.events.index', [
                'community' => null,
                'events' => collect(),
                'counts' => [
                    'total' => 0,
                    'active' => 0,
                    'published' => 0,
                    'registration_closed' => 0,
                    'ongoing' => 0,
                    'completed' => 0,
                    'draft' => 0,
                    'cancelled' => 0,
                    'total_participants' => 0,
                ],
                'selectedStatus' => 'active',
                'search' => '',
            ]);
        }

        Event::syncLifecycleForCommunity((int) $community->id);

        $allEvents = $community->events()->get();
        $counts = [
            'total' => $allEvents->count(),
            'active' => $allEvents->whereIn('status', ['published', 'registration_closed', 'ongoing'])->count(),
            'published' => $allEvents->where('status', 'published')->count(),
            'registration_closed' => $allEvents->where('status', 'registration_closed')->count(),
            'ongoing' => $allEvents->where('status', 'ongoing')->count(),
            'completed' => $allEvents->where('status', 'completed')->count(),
            'draft' => $allEvents->where('status', 'draft')->count(),
            'cancelled' => $allEvents->where('status', 'cancelled')->count(),
            'total_participants' => $allEvents->sum('participants_count'),
        ];

        $query = $community->events();

        $allowedStatuses = ['active', 'all', 'published', 'registration_closed', 'ongoing', 'completed', 'draft', 'cancelled'];
        $selectedStatus = $request->query('status', 'active');
        if (!in_array($selectedStatus, $allowedStatuses, true)) {
            $selectedStatus = 'active';
        }

        if ($selectedStatus === 'active') {
            $query->whereIn('status', ['published', 'registration_closed', 'ongoing']);
        } elseif ($selectedStatus !== 'all') {
            $query->where('status', $selectedStatus);
        }

        $search = trim($request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', ['%' . strtolower($search) . '%'])
                  ->orWhereRaw('LOWER(location) LIKE ?', ['%' . strtolower($search) . '%']);
            });
        }

        $events = $query->orderBy('event_date', 'desc')
                        ->orderBy('start_time', 'desc')
                        ->paginate(10)
                        ->withQueryString();

        $events->getCollection()->each(function (Event $event): void {
            $filled = (int) $event->participants_count;
            $capacity = $event->capacity;

            $event->setAttribute('capacity_filled', $filled);
            $event->setAttribute('capacity_is_full', $event->isFull());
            $event->setAttribute('capacity_percentage', $capacity === null ? null : $event->fillPercentage());
            $event->setAttribute('capacity_remaining', $capacity === null ? null : max(0, $capacity - $filled));
        });

        return view('penyedia-komunitas.events.index', compact(
            'community', 'events', 'counts', 'selectedStatus', 'search'
        ));
    }

    public function create()
    {
        $community = Community::where('owner_id', Auth::id())->first();

        if (! $community || ! $community->is_active) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Komunitas Anda sedang ditangguhkan dan tidak dapat membuat event baru.' . ($community?->suspended_reason ? ' Alasan: ' . $community->suspended_reason : ''));
        }

        return view('penyedia-komunitas.events.create_event', compact('community'));
    }

    public function store(Request $request)
    {
        @ini_set('max_execution_time', '180');
        @set_time_limit(180);

        $user = Auth::user();
        $community = Community::where('owner_id', $user->id)->firstOrFail();

        if (! $community->is_active) {
            $message = 'Komunitas Anda sedang ditangguhkan dan tidak dapat membuat event baru.' . ($community->suspended_reason ? ' Alasan: ' . $community->suspended_reason : '');

            return back()->withInput()->with('error', $message)->withErrors(['community' => $message]);
        }

        $isDraft = ($request->input('action') === 'draft') || ($request->input('status') === 'draft');
        $initialStatus = $isDraft ? 'draft' : 'published';
        $r = $isDraft ? 'nullable' : 'required';
        $paidRequest = $request->input('is_paid') === '1' || (float) $request->input('registration_fee', 0) > 0;
        $requestedCategory = $request->input('payment_category');
        if ($paidRequest && $requestedCategory === 'bank') {
            $request->merge([
                'payment_method' => $request->input('payment_method') ?: $community->payment_bank,
                'payment_account' => $request->input('payment_account') ?: $community->payment_account,
                'payment_account_name' => $request->input('payment_account_name') ?: $community->payment_account_name,
            ]);
        }
        $mustHavePayment = !$isDraft && $paidRequest;

        $validated = $request->validate([
            'title' => 'required|string|max:80',
            'type' => 'required|string|in:fun_match,tournament,gathering,workshop,other',
            'description' => 'required|string|max:5000',
            'rundown' => 'nullable|string|max:5000',
            'cover_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'qris_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'event_date' => $r . '|date',
            'registration_close_at' => $r . '|date|before_or_equal:event_date',
            'timezone' => 'nullable|in:WIB,WITA,WIT',
            'start_time' => $r,
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'location' => $r . '|string|max:255',
            'maps_url' => 'nullable|url|max:255',
            'capacity_type' => 'nullable|in:limited,unlimited',
            'capacity' => 'nullable|integer|min:1|max:100000',
            'is_paid' => 'nullable|in:0,1',
            'registration_fee' => [$mustHavePayment ? 'required' : 'nullable', 'numeric', $mustHavePayment ? 'min:0.01' : 'min:0', 'max:99999999'],
            'payment_category' => [$mustHavePayment ? 'required' : 'nullable', 'in:bank,qris,ewallet,cash'],
            'payment_method' => ['exclude_unless:payment_category,bank', $mustHavePayment ? 'required' : 'nullable', 'string', 'max:100'],
            'payment_account' => ['exclude_unless:payment_category,bank', $mustHavePayment ? 'required' : 'nullable', 'regex:/^[0-9]{6,20}$/'],
            'payment_account_name' => ['exclude_unless:payment_category,bank', $mustHavePayment ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^[\p{L}\s.\'-]+$/u'],
            'requirements' => 'nullable|string|max:5000',
            'organizer_contact' => 'nullable|string|max:255',
            'action' => 'nullable|string|in:draft,publish',
            'status' => 'nullable|string|in:draft,published',
        ], [
            'title.required' => 'Nama event wajib diisi.',
            'title.max' => 'Nama event tidak boleh lebih dari 80 karakter agar tampilan tetap rapi.',
            'type.required' => 'Pilih salah satu jenis event.',
            'type.in' => 'Jenis event yang dipilih tidak valid.',
            'description.required' => 'Deskripsi event wajib diisi.',
            'description.max' => 'Deskripsi event tidak boleh melebihi 5.000 karakter.',
            'rundown.max' => 'Susunan rundown acara tidak boleh melebihi 5.000 karakter.',
            'cover_image.image' => 'File foto sampul harus berupa gambar.',
            'cover_image.mimes' => 'Format gambar sampul harus bertipe JPG, JPEG, PNG, atau WEBP.',
            'cover_image.max' => 'Ukuran foto sampul maksimal 2MB. Foto yang Anda pilih terlalu besar dan ditolak.',
            'qris_image.image' => 'File barcode QRIS harus berupa gambar.',
            'qris_image.mimes' => 'Format foto barcode QRIS harus JPG, PNG, atau WEBP.',
            'qris_image.max' => 'Ukuran barcode QRIS maksimal 2MB.',
            'event_date.required' => 'Tanggal pelaksanaan event wajib diisi.',
            'event_date.date' => 'Format tanggal pelaksanaan event tidak valid.',
            'registration_close_at.required' => 'Batas penutupan pendaftaran wajib diisi.',
            'registration_close_at.date' => 'Format batas penutupan pendaftaran tidak valid.',
            'registration_close_at.before_or_equal' => 'Batas penutupan pendaftaran tidak boleh melewati tanggal acara.',
            'start_time.required' => 'Waktu mulai event wajib diisi.',
            'location.required' => 'Nama tempat / lokasi event wajib diisi.',
            'location.max' => 'Nama lokasi tidak boleh lebih dari 255 karakter.',
            'maps_url.url' => 'Format link Google Maps tidak valid (harus diawali http:// atau https://).',
            'maps_url.max' => 'Link Google Maps maksimal 255 karakter sesuai batas database.',
            'capacity.min' => 'Kuota peserta minimal 1 orang.',
            'capacity.max' => 'Kuota peserta maksimal 100.000 orang.',
            'registration_fee.min' => $mustHavePayment ? 'Biaya event berbayar harus lebih besar dari Rp 0.' : 'Biaya pendaftaran tidak boleh bernilai negatif.',
            'registration_fee.max' => 'Biaya pendaftaran maksimal Rp 99.999.999.',
            'payment_method.max' => 'Metode / nama bank maksimal 100 karakter.',
            'payment_category.required' => 'Pilih metode transfer manual bank atau QRIS untuk event berbayar.',
            'payment_account.required' => 'Nomor VA wajib diisi untuk transfer bank.',
            'payment_account.regex' => 'Nomor VA harus berupa 6 sampai 20 digit angka.',
            'payment_account_name.required' => 'Nama pemilik rekening wajib diisi untuk transfer bank.',
            'payment_account_name.max' => 'Nama pemilik rekening maksimal 255 karakter.',
            'payment_account_name.regex' => 'Nama pemilik rekening hanya boleh berisi huruf (tanpa angka).',
            'requirements.max' => 'Syarat & ketentuan peserta maksimal 5.000 karakter.',
            'organizer_contact.max' => 'Kontak penyelenggara maksimal 255 karakter.',
        ]);

        if ($mustHavePayment && !in_array($validated['payment_category'], ['bank', 'qris'], true)) {
            return back()->withInput()->withErrors([
                'payment_category' => 'Event berbayar hanya mendukung transfer manual bank atau QRIS.',
            ]);
        }
        if (
            $mustHavePayment
            && $validated['payment_category'] === 'qris'
            && !$request->hasFile('qris_image')
            && !$community->payment_qris_image
        ) {
            return back()->withInput()->withErrors([
                'qris_image' => 'Unggah gambar QRIS atau simpan QRIS default komunitas terlebih dahulu.',
            ]);
        }

        $overlapChecker = app(ProviderActivityOverlap::class);
        $overlapWarnings = [];
        if (!empty($validated['event_date']) && !empty($validated['start_time'])) {
            $overlaps = $overlapChecker->inspect(
                (int) $community->id,
                $validated['event_date'],
                $validated['start_time'],
                $validated['end_time'] ?? null,
                $validated['location'] ?? '',
            );
            if ($overlaps['blocking'] !== []) {
                return back()->withInput()->withErrors(['event_date' => implode(' ', $overlaps['blocking'])]);
            }
            $overlapWarnings = $overlaps['warnings'];
        }

        // Verifikasi Komunitas: Hanya jika mempublikasikan event berbayar
        $isPaidEvent = ($request->is_paid === '1') || ((float) ($validated['registration_fee'] ?? 0) > 0);
        if (!$isDraft && $isPaidEvent && !$community->isVerified()) {
            return back()->withInput()->withErrors([
                'is_paid' => 'Komunitas Anda belum terverifikasi. Hanya komunitas terverifikasi yang dapat membuat event berbayar (tiket). Komunitas yang belum terverifikasi hanya dapat membuat jadwal dan event gratis, atau simpan sebagai Draft terlebih dahulu.',
            ]);
        }

        // Upload Cover Image
        $coverPath = null;
        if ($request->hasFile('cover_image')) {
            $disk = config('filesystems.default');
            try {
                $coverPath = $request->file('cover_image')->store('events/covers', $disk);
            } catch (\Throwable $e) {
                Log::error('Gagal mengunggah cover event ke storage: ' . $e->getMessage());
                return back()->withInput()->withErrors([
                    'cover_image' => 'Gagal mengunggah gambar sampul karena masalah jaringan ke cloud storage. Silakan coba lagi atau gunakan gambar yang lebih ringkas.',
                ]);
            }
        }

        // Simpan QRIS khusus event bila dipilih; QRIS komunitas dipakai sebagai fallback.
        $qrisPath = null;
        if ($paidRequest && ($validated['payment_category'] ?? null) === 'qris' && $request->hasFile('qris_image')) {
            $disk = config('filesystems.default');
            try {
                $qrisPath = $request->file('qris_image')->store('events/qris', $disk);
            } catch (\Throwable $e) {
                Log::error('Gagal mengunggah barcode QRIS ke storage: ' . $e->getMessage());
                return back()->withInput()->withErrors([
                    'qris_image' => 'QRIS gagal disimpan. Silakan coba lagi.',
                ]);
            }
            if (!$qrisPath) {
                return back()->withInput()->withErrors([
                    'qris_image' => 'QRIS gagal disimpan. Silakan coba lagi.',
                ]);
            }
        }

        // Format Description (sertakan Rundown jika ada)
        $description = $validated['description'];
        if (!empty($validated['rundown'])) {
            $description .= "\n\n--- RUNDOWN ACARA ---\n" . $validated['rundown'];
        }

        // Format Requirements (sertakan info pembayaran dan kontak jika ada)
        $requirements = $validated['requirements'] ?? '';
        $extraInfo = [];
        if (!empty($validated['timezone'])) {
            $extraInfo[] = "Zona Waktu Acara: " . $validated['timezone'];
        }
        if (!empty($validated['organizer_contact'])) {
            $extraInfo[] = "Kontak Penyelenggara: " . $validated['organizer_contact'];
        }

        if (!empty($extraInfo)) {
            $requirements = trim($requirements . "\n\n--- INFORMASI PENDAFTARAN & KONTAK ---\n" . implode("\n", $extraInfo));
        }

        // Kapasitas dan Biaya
        $capacity = ($request->capacity_type === 'unlimited') ? null : ($validated['capacity'] ?? null);
        $registrationFee = $paidRequest ? ($validated['registration_fee'] ?? 0) : 0;
        $paymentCategory = $paidRequest ? ($validated['payment_category'] ?? null) : null;
        $paymentMethod = $paymentCategory === 'bank' ? ($validated['payment_method'] ?? null) : null;
        $paymentAccount = $paymentCategory === 'bank' ? ($validated['payment_account'] ?? null) : null;
        $paymentAccountName = $paymentCategory === 'bank' ? ($validated['payment_account_name'] ?? null) : null;

        // Generate Unique Slug
        $slug = Str::slug($validated['title']) . '-' . Str::lower(Str::random(6));

        // Create Event
        $blockingOverlaps = [];
        DB::transaction(function () use ($community, $validated, $overlapChecker, &$blockingOverlaps, $slug, $description, $coverPath, $qrisPath, $capacity, $registrationFee, $paymentCategory, $paymentMethod, $paymentAccount, $paymentAccountName, $requirements, $isDraft, $initialStatus) {
            Community::whereKey($community->id)->lockForUpdate()->firstOrFail();

            if (!empty($validated['event_date']) && !empty($validated['start_time'])) {
                $overlaps = $overlapChecker->inspect(
                    (int) $community->id,
                    $validated['event_date'],
                    $validated['start_time'],
                    $validated['end_time'] ?? null,
                    $validated['location'] ?? '',
                );
                $blockingOverlaps = $overlaps['blocking'];
                if ($blockingOverlaps !== []) {
                    return;
                }
            }

            Event::create([
                'community_id' => $community->id,
                'title' => $validated['title'],
                'slug' => $slug,
                'description' => $description,
                'cover_image' => $coverPath,
                'qris_image' => $qrisPath,
                'type' => $validated['type'],
                'location' => $validated['location'],
                'maps_url' => $validated['maps_url'] ?? null,
                'event_date' => $validated['event_date'] ?? null,
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'capacity' => $capacity,
                'registration_fee' => $registrationFee,
                'payment_category' => $paymentCategory,
                'payment_method' => $paymentMethod,
                'payment_account' => $paymentAccount,
                'payment_account_name' => $paymentAccountName,
                'requirements' => $requirements ?: null,
                'registration_open_at' => $isDraft ? null : now(),
                'registration_close_at' => $validated['registration_close_at'] ?? null,
                'status' => $initialStatus,
                'participants_count' => 0,
                'is_active' => true,
            ]);
        });

        if ($blockingOverlaps !== []) {
            return back()->withInput()->withErrors(['event_date' => implode(' ', $blockingOverlaps)]);
        }

        $message = $isDraft
            ? 'Draft event "' . $validated['title'] . '" berhasil disimpan!'
            : 'Event "' . $validated['title'] . '" berhasil dipublikasikan!';

        $redirect = redirect()->route('penyedia-komunitas.events.index')->with('success', $message);

        return $overlapWarnings !== []
            ? $redirect->with('warning', implode(' ', array_unique($overlapWarnings)))
            : $redirect;
    }

    public function edit(Event $event)
    {
        $this->authorizeEventOwnership($event);

        if (!$event->canBeEdited()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Event yang sudah selesai atau dibatalkan tidak dapat diedit.');
        }

        $community = $event->community;

        // Parse extracted rundown and extra info for edit form
        $parsed = $this->parseEventFields($event);

        return view('penyedia-komunitas.events.create_event', compact('community', 'event', 'parsed'));
    }

    public function update(Request $request, Event $event)
    {
        @ini_set('max_execution_time', '180');
        @set_time_limit(180);

        $this->authorizeEventOwnership($event);

        if (!$event->canBeEdited()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Event yang sudah selesai atau dibatalkan tidak dapat diedit.');
        }

        $community = $event->community;
        $isDraftAction = ($request->input('action') === 'draft') || ($request->input('status') === 'draft');
        $willPublish = $event->status !== 'draft' || !$isDraftAction;
        $paidRequest = $request->input('is_paid') === '1' || (float) $request->input('registration_fee', 0) > 0;
        $requestedCategory = $request->input('payment_category');
        if ($paidRequest && $requestedCategory === 'bank') {
            $request->merge([
                'payment_method' => $request->input('payment_method') ?: ($event->payment_method ?: $community->payment_bank),
                'payment_account' => $request->input('payment_account') ?: ($event->payment_account ?: $community->payment_account),
                'payment_account_name' => $request->input('payment_account_name') ?: ($event->payment_account_name ?: $community->payment_account_name),
            ]);
        }
        $mustHavePayment = $willPublish && $paidRequest;

        $validated = $request->validate([
            'title' => 'required|string|max:80',
            'type' => 'required|string|in:fun_match,tournament,gathering,workshop,other',
            'description' => 'required|string|max:5000',
            'rundown' => 'nullable|string|max:5000',
            'cover_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'qris_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'event_date' => 'required|date',
            'registration_close_at' => 'required|date|before_or_equal:event_date',
            'timezone' => 'nullable|string|in:WIB,WITA,WIT',
            'start_time' => 'required',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'location' => 'required|string|max:255',
            'maps_url' => 'nullable|url|max:255',
            'capacity_type' => 'nullable|string|in:limited,unlimited',
            'capacity' => 'nullable|integer|min:1|max:100000',
            'is_paid' => 'nullable|string|in:0,1',
            'registration_fee' => [$mustHavePayment ? 'required' : 'nullable', 'numeric', $mustHavePayment ? 'min:0.01' : 'min:0', 'max:99999999'],
            'payment_category' => [$mustHavePayment ? 'required' : 'nullable', 'in:bank,qris,ewallet,cash'],
            'payment_method' => ['exclude_unless:payment_category,bank', $mustHavePayment ? 'required' : 'nullable', 'string', 'max:100'],
            'payment_account' => ['exclude_unless:payment_category,bank', $mustHavePayment ? 'required' : 'nullable', 'regex:/^[0-9]{6,20}$/'],
            'payment_account_name' => ['exclude_unless:payment_category,bank', $mustHavePayment ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^[\p{L}\s.\'-]+$/u'],
            'requirements' => 'nullable|string|max:5000',
            'organizer_contact' => 'nullable|string|max:255',
            'action' => 'nullable|string|in:draft,publish',
            'status' => 'nullable|string|in:draft,published',
        ], [
            'title.required' => 'Nama event wajib diisi.',
            'title.max' => 'Nama event tidak boleh lebih dari 80 karakter agar tampilan tetap rapi.',
            'type.required' => 'Pilih jenis event.',
            'type.in' => 'Jenis event yang dipilih tidak valid.',
            'description.required' => 'Deskripsi event wajib diisi.',
            'description.max' => 'Deskripsi event tidak boleh melebihi 5.000 karakter.',
            'rundown.max' => 'Susunan rundown acara tidak boleh melebihi 5.000 karakter.',
            'cover_image.image' => 'File foto sampul harus berupa gambar.',
            'cover_image.mimes' => 'Format gambar sampul harus bertipe JPG, JPEG, PNG, atau WEBP.',
            'cover_image.max' => 'Ukuran foto sampul maksimal 2MB. Foto yang Anda pilih terlalu besar dan ditolak.',
            'qris_image.image' => 'File barcode QRIS harus berupa gambar.',
            'qris_image.mimes' => 'Format foto QRIS harus JPG, PNG, atau WEBP.',
            'qris_image.max' => 'Ukuran QRIS maksimal 2MB.',
            'event_date.required' => 'Tanggal pelaksanaan event wajib diisi.',
            'event_date.date' => 'Format tanggal pelaksanaan event tidak valid.',
            'registration_close_at.required' => 'Batas penutupan pendaftaran wajib diisi.',
            'registration_close_at.date' => 'Format batas penutupan pendaftaran tidak valid.',
            'registration_close_at.before_or_equal' => 'Batas penutupan pendaftaran tidak boleh melewati tanggal acara.',
            'start_time.required' => 'Waktu mulai event wajib diisi.',
            'location.required' => 'Nama tempat / lokasi event wajib diisi.',
            'location.max' => 'Nama lokasi tidak boleh lebih dari 255 karakter.',
            'maps_url.url' => 'Format link Google Maps tidak valid (harus diawali http:// atau https://).',
            'maps_url.max' => 'Link Google Maps maksimal 255 karakter sesuai batas database.',
            'capacity.min' => 'Kuota peserta minimal 1 orang.',
            'capacity.max' => 'Kuota peserta maksimal 100.000 orang.',
            'registration_fee.min' => $mustHavePayment ? 'Biaya event berbayar harus lebih besar dari Rp 0.' : 'Biaya pendaftaran tidak boleh bernilai negatif.',
            'registration_fee.max' => 'Biaya pendaftaran maksimal Rp 99.999.999.',
            'payment_method.max' => 'Metode / nama bank maksimal 100 karakter.',
            'payment_category.required' => 'Pilih metode transfer manual bank atau QRIS untuk event berbayar.',
            'registration_fee.required' => 'Nominal biaya pendaftaran wajib diisi untuk event berbayar.',
            'payment_account.required' => 'Nomor VA wajib diisi untuk transfer bank.',
            'payment_account.regex' => 'Nomor VA harus berupa 6 sampai 20 digit angka.',
            'payment_account_name.required' => 'Nama pemilik rekening wajib diisi untuk transfer bank.',
            'payment_account_name.max' => 'Nama pemilik rekening maksimal 255 karakter.',
            'payment_account_name.regex' => 'Nama pemilik rekening hanya boleh berisi huruf (tanpa angka).',
            'requirements.max' => 'Syarat & ketentuan peserta maksimal 5.000 karakter.',
            'organizer_contact.max' => 'Kontak penyelenggara maksimal 255 karakter.',
        ]);

        if ($mustHavePayment && !in_array($validated['payment_category'], ['bank', 'qris'], true)) {
            return back()->withInput()->withErrors([
                'payment_category' => 'Event berbayar hanya mendukung transfer manual bank atau QRIS.',
            ]);
        }
        if (
            $mustHavePayment
            && $validated['payment_category'] === 'qris'
            && !$request->hasFile('qris_image')
            && !$event->qris_image
            && !$community->payment_qris_image
        ) {
            return back()->withInput()->withErrors([
                'qris_image' => 'Unggah gambar QRIS atau simpan QRIS default komunitas terlebih dahulu.',
            ]);
        }

        $overlapChecker = app(ProviderActivityOverlap::class);
        $overlaps = $overlapChecker->inspect(
            (int) $community->id,
            $validated['event_date'],
            $validated['start_time'],
            $validated['end_time'] ?? null,
            $validated['location'],
            ignoreEventId: (int) $event->id,
        );
        if ($overlaps['blocking'] !== []) {
            return back()->withInput()->withErrors(['event_date' => implode(' ', $overlaps['blocking'])]);
        }
        $overlapWarnings = $overlaps['warnings'];

        // Status logic on update:
        // Event yang sudah terbit / bukan draft tidak boleh dikembalikan ke status draft
        if ($event->status === 'draft') {
            $newStatus = $isDraftAction ? 'draft' : 'published';
        } else {
            $newStatus = $event->status;
        }

        // Pengecekan komunitas verified jika event berbayar dan akan dipublikasikan / sedang terbit
        $isPaidEvent = $paidRequest;
        if ($newStatus !== 'draft' && $isPaidEvent && !$community->isVerified()) {
            return back()->withInput()->withErrors([
                'is_paid' => 'Komunitas Anda belum terverifikasi. Hanya komunitas terverifikasi yang dapat membuat event berbayar (tiket).',
            ]);
        }

        // Kapasitas tidak boleh di bawah jumlah peserta aktif
        $capacity = ($request->capacity_type === 'unlimited') ? null : ($validated['capacity'] ?? null);
        $activeParticipants = $event->activeParticipantsCount();
        if ($capacity !== null && $capacity < $activeParticipants) {
            return back()->withInput()->withErrors([
                'capacity' => "Kapasitas tidak boleh lebih kecil dari jumlah peserta aktif yang sudah terdaftar ({$activeParticipants} peserta).",
            ]);
        }

        // Handle Cover Image: jika ganti, hapus file lama dari disk
        $coverPath = $event->cover_image;
        if ($request->hasFile('cover_image')) {
            $disk = config('filesystems.default');
            try {
                if ($event->cover_image && Storage::disk($disk)->exists($event->cover_image)) {
                    Storage::disk($disk)->delete($event->cover_image);
                }
                $coverPath = $request->file('cover_image')->store('events/covers', $disk);
            } catch (\Throwable $e) {
                Log::error('Gagal mengunggah cover event baru ke storage: ' . $e->getMessage());
                return back()->withInput()->withErrors([
                    'cover_image' => 'Gagal mengunggah gambar sampul baru karena kendala jaringan storage. Silakan coba lagi.',
                ]);
            }
        }

        // Format Description (sertakan Rundown jika ada)
        $description = $validated['description'];
        if (!empty($validated['rundown'])) {
            $description .= "\n\n--- RUNDOWN ACARA ---\n" . $validated['rundown'];
        }

        // Format Requirements
        $requirements = $validated['requirements'] ?? '';
        $extraInfo = [];
        if (!empty($validated['timezone'])) {
            $extraInfo[] = "Zona Waktu Acara: " . $validated['timezone'];
        }
        if (!empty($validated['organizer_contact'])) {
            $extraInfo[] = "Kontak Penyelenggara: " . $validated['organizer_contact'];
        }

        if (!empty($extraInfo)) {
            $requirements = trim($requirements . "\n\n--- INFORMASI PENDAFTARAN & KONTAK ---\n" . implode("\n", $extraInfo));
        }

        $registrationFee = $paidRequest ? ($validated['registration_fee'] ?? 0) : 0;
        $paymentCategory = $paidRequest ? ($validated['payment_category'] ?? null) : null;
        $paymentMethod = $paymentCategory === 'bank' ? ($validated['payment_method'] ?? null) : null;
        $paymentAccount = $paymentCategory === 'bank' ? ($validated['payment_account'] ?? null) : null;
        $paymentAccountName = $paymentCategory === 'bank' ? ($validated['payment_account_name'] ?? null) : null;
        $oldQrisPath = $event->qris_image;
        $qrisPath = $oldQrisPath;
        if (!$paidRequest || $paymentCategory !== 'qris') {
            $qrisPath = null;
        } elseif ($request->hasFile('qris_image')) {
            try {
                $qrisPath = $request->file('qris_image')->store('events/qris', config('filesystems.default'));
            } catch (\Throwable $e) {
                Log::error('Gagal mengunggah barcode QRIS event: ' . $e->getMessage());
                return back()->withInput()->withErrors(['qris_image' => 'QRIS gagal disimpan. Silakan coba lagi.']);
            }
            if (!$qrisPath) {
                return back()->withInput()->withErrors(['qris_image' => 'QRIS gagal disimpan. Silakan coba lagi.']);
            }
        }

        $updateData = [
            'title' => $validated['title'],
            'description' => $description,
            'cover_image' => $coverPath,
            'type' => $validated['type'],
            'location' => $validated['location'],
            'maps_url' => $validated['maps_url'] ?? null,
            'event_date' => $validated['event_date'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'] ?? null,
            'capacity' => $capacity,
            'registration_fee' => $registrationFee,
            'payment_category' => $paymentCategory,
            'payment_method' => $paymentMethod,
            'payment_account' => $paymentAccount,
            'payment_account_name' => $paymentAccountName,
            'qris_image' => $qrisPath,
            'requirements' => $requirements ?: null,
            'registration_close_at' => $validated['registration_close_at'],
            'status' => $newStatus,
        ];

        // Jika transisi dari draft ke published, set registration_open_at jika belum ada
        if ($newStatus === 'published' && !$event->registration_open_at) {
            $updateData['registration_open_at'] = now();
        }

        $blockingOverlaps = [];
        DB::transaction(function () use ($community, $event, $updateData, $overlapChecker, &$blockingOverlaps) {
            Community::whereKey($community->id)->lockForUpdate()->firstOrFail();
            $overlaps = $overlapChecker->inspect(
                (int) $community->id,
                $updateData['event_date'],
                $updateData['start_time'],
                $updateData['end_time'],
                $updateData['location'],
                ignoreEventId: (int) $event->id,
            );
            $blockingOverlaps = $overlaps['blocking'];
            if ($blockingOverlaps !== []) {
                return;
            }

            $event->update($updateData);
        });

        if ($blockingOverlaps !== []) {
            if ($qrisPath && $qrisPath !== $oldQrisPath) {
                Storage::disk(config('filesystems.default'))->delete($qrisPath);
            }
            return back()->withInput()->withErrors(['event_date' => implode(' ', $blockingOverlaps)]);
        }

        if ($oldQrisPath && $oldQrisPath !== $qrisPath) {
            Storage::disk(config('filesystems.default'))->delete($oldQrisPath);
        }

        $redirect = redirect()->route('penyedia-komunitas.events.index')
            ->with('success', 'Perubahan event "' . $validated['title'] . '" berhasil disimpan!');

        return $overlapWarnings !== []
            ? $redirect->with('warning', implode(' ', array_unique($overlapWarnings)))
            : $redirect;
    }

    public function publish(Event $event)
    {
        $this->authorizeEventOwnership($event);

        if (!$event->canBePublished()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Hanya event dengan status Draft yang dapat dipublikasikan.');
        }

        if ((float) $event->registration_fee > 0) {
            $community = $event->community;
            $hasBankDestination = $event->payment_category === 'bank'
                && filled($event->payment_method ?: $community?->payment_bank)
                && preg_match('/^[0-9]{6,20}$/', (string) ($event->payment_account ?: $community?->payment_account))
                && filled($event->payment_account_name ?: $community?->payment_account_name);
            $hasQrisDestination = $event->payment_category === 'qris'
                && filled($event->qris_image ?: $community?->payment_qris_image);

            if (!$hasBankDestination && !$hasQrisDestination) {
                return redirect()->route('penyedia-komunitas.events.index')
                    ->with('error', 'Lengkapi tujuan transfer manual bank atau QRIS sebelum mempublikasikan event berbayar.');
            }
        }

        if ($event->registration_fee > 0 && !$event->community->isVerified()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Komunitas Anda belum terverifikasi. Hanya komunitas terverifikasi yang dapat mempublikasikan event berbayar.');
        }

        $event->update([
            'status' => 'published',
            'registration_open_at' => $event->registration_open_at ?? now(),
        ]);

        return redirect()->route('penyedia-komunitas.events.index')
            ->with('success', 'Event "' . $event->title . '" berhasil dipublikasikan!');
    }

    public function closeRegistration(Event $event)
    {
        $this->authorizeEventOwnership($event);

        if (!$event->canCloseRegistration()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Pendaftaran hanya dapat ditutup untuk event yang sedang berstatus Pendaftaran Dibuka.');
        }

        $event->update([
            'status' => 'registration_closed',
            'registration_close_at' => now(),
        ]);

        return redirect()->route('penyedia-komunitas.events.index')
            ->with('success', 'Pendaftaran untuk event "' . $event->title . '" berhasil ditutup.');
    }

    public function cancel(Event $event)
    {
        $this->authorizeEventOwnership($event);

        if (!$event->canBeCancelled()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Event ini tidak dapat dibatalkan.');
        }

        DB::transaction(function () use ($event) {
            $event->update(['status' => 'cancelled']);

            // Peserta aktif yang perlu diberi tahu
            $participants = $event->participants()
                ->whereIn('status', ['registered', 'waiting_list', 'waiting_payment'])
                ->get();

            $notifications = [];
            $now = now();
            $dateFormatted = $event->event_date ? $event->event_date->translatedFormat('d F Y') : 'yang dijadwalkan';

            foreach ($participants as $p) {
                $notifications[] = [
                    'user_id' => $p->user_id,
                    'type' => NotificationType::EVENT_CANCELLED,
                    'title' => 'Event Dibatalkan: ' . $event->title,
                    'body' => 'Pemberitahuan: Event "' . $event->title . '" (' . $dateFormatted . ') telah dibatalkan oleh penyelenggara komunitas.',
                    'data' => json_encode([
                        'event_id' => $event->id,
                        'event_title' => $event->title,
                        'cancelled_at' => $now->toDateTimeString(),
                    ]),
                    'notifiable_type' => Event::class,
                    'notifiable_id' => $event->id,
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // Insert massal per 500 baris
            foreach (array_chunk($notifications, 500) as $chunk) {
                UserAnnouncement::insert($chunk);
            }
        });

        return redirect()->route('penyedia-komunitas.events.index')
            ->with('success', 'Event "' . $event->title . '" berhasil dibatalkan dan notifikasi telah dikirim ke seluruh peserta.');
    }

    public function destroy(Event $event)
    {
        $this->authorizeEventOwnership($event);

        if (!$event->canBeDeleted()) {
            return redirect()->route('penyedia-komunitas.events.index')
                ->with('error', 'Event yang sudah memiliki peserta tidak dapat dihapus. Silakan gunakan fitur Batalkan Event.');
        }

        $title = $event->title;
        $event->delete();

        return redirect()->route('penyedia-komunitas.events.index')
            ->with('success', 'Event "' . $title . '" berhasil dihapus.');
    }

    protected function authorizeEventOwnership(Event $event): void
    {
        $user = Auth::user();
        if (!$event->community || (int) $event->community->owner_id !== (int) $user->id) {
            abort(403, 'Anda tidak memiliki hak akses ke event ini.');
        }
    }

    protected function parseEventFields(Event $event): array
    {
        $description = $event->description ?? '';
        $rundown = '';
        if (str_contains($description, "\n\n--- RUNDOWN ACARA ---\n")) {
            $parts = explode("\n\n--- RUNDOWN ACARA ---\n", $description, 2);
            $description = $parts[0];
            $rundown = $parts[1] ?? '';
        }

        $requirements = $event->requirements ?? '';
        $timezone = $event->timezone ?: 'WIB';
        $paymentMethod = '';
        $paymentAccount = '';
        $organizerContact = '';

        if (str_contains($requirements, "\n\n--- INFORMASI PENDAFTARAN & KONTAK ---\n")) {
            $parts = explode("\n\n--- INFORMASI PENDAFTARAN & KONTAK ---\n", $requirements, 2);
            $requirements = $parts[0];
            $extra = $parts[1] ?? '';

            foreach (explode("\n", $extra) as $line) {
                $line = trim($line);
                if (str_starts_with($line, 'Zona Waktu Acara: ')) {
                    $timezone = trim(str_replace('Zona Waktu Acara: ', '', $line));
                } elseif (str_starts_with($line, 'Metode Pembayaran: ')) {
                    $paymentMethod = trim(str_replace('Metode Pembayaran: ', '', $line));
                } elseif (str_starts_with($line, 'No. Rekening / Tujuan: ')) {
                    $paymentAccount = trim(str_replace('No. Rekening / Tujuan: ', '', $line));
                } elseif (str_starts_with($line, 'Kontak Penyelenggara: ')) {
                    $organizerContact = trim(str_replace('Kontak Penyelenggara: ', '', $line));
                }
            }
        }

        return [
            'description' => $description,
            'rundown' => $rundown,
            'requirements' => $requirements,
            'timezone' => in_array($timezone, ['WIB', 'WITA', 'WIT'], true) ? $timezone : 'WIB',
            'payment_method' => $paymentMethod,
            'payment_account' => $paymentAccount,
            'organizer_contact' => $organizerContact,
        ];
    }

    private function extraErrors(Request $r, ?Event $event): array
    {
        $e = [];

        if ($r->event_date && $r->registration_close_at
            && Carbon::parse($r->registration_close_at)->toDateString() > Carbon::parse($r->event_date)->toDateString()) {
            $e['registration_close_at'] = 'Batas pendaftaran tidak boleh melewati tanggal acara.';
        }

        if ($r->capacity_type !== 'unlimited' && !$r->capacity) {
            $e['capacity'] = 'Kuota peserta wajib diisi minimal 1.';
        }

        if ($r->is_paid === '1') {
            if ((float) $r->registration_fee <= 0) {
                $e['registration_fee'] = 'Nominal biaya pendaftaran wajib diisi.';
            }
            $cat = $r->payment_category;
            if ($cat === 'qris') {
                if (!$r->hasFile('qris_image') && !$event?->qris_image) {
                    $e['qris_image'] = 'Foto barcode QRIS wajib diunggah.';
                }
            } elseif (in_array($cat, ['bank', 'ewallet']) && !filled($r->payment_account)) {
                $e['payment_account'] = 'Nomor rekening / tujuan pembayaran wajib diisi.';
            }
        }

        return $e;
    }

    private function payload(Request $r, array $v): array
    {
        $paid = ($v['is_paid'] ?? '0') === '1';
        $cat = $paid ? ($v['payment_category'] ?? null) : null;
        $type = $v['type'] ?? 'other';

        return [
            'title' => $v['title'],
            'description' => $v['description'] ?? null,
            'rundown' => $v['rundown'] ?? null,
            'type' => $type === 'conference' ? 'workshop' : $type,
            'sport_category' => $v['sport_category'] ?? null,
            'location' => $v['location'] ?? null,
            'maps_url' => $v['maps_url'] ?? null,
            'event_date' => $v['event_date'] ?? null,
            'start_time' => $v['start_time'] ?? null,
            'end_time' => $v['end_time'] ?? null,
            'timezone' => $v['timezone'] ?? 'WIB',
            'registration_close_at' => $v['registration_close_at'] ?? null,
            'capacity' => $r->capacity_type === 'unlimited' ? null : ($v['capacity'] ?? null),
            'registration_fee' => $paid ? ($v['registration_fee'] ?? 0) : 0,
            'payment_category' => $cat,
            'payment_method' => $cat ? ($v['payment_method'] ?? null) : null,
            'payment_account' => in_array($cat, ['bank', 'ewallet']) ? ($v['payment_account'] ?? null) : null,
            'requirements' => $v['requirements'] ?? null,
            'organizer_contact' => $v['organizer_contact'] ?? null,
        ];
    }

    private function handleFiles(Request $r, ?Event $event, array &$data): void
    {
        $disk = config('filesystems.default');

        if ($r->hasFile('cover_image')) {
            if ($event?->cover_image) {
                Storage::disk($disk)->delete($event->cover_image);
            }
            $data['cover_image'] = $r->file('cover_image')->store('events/covers', $disk);
        }

        $usesQris = ($data['payment_category'] ?? null) === 'qris';
        if ($usesQris && $r->hasFile('qris_image')) {
            if ($event?->qris_image) {
                Storage::disk($disk)->delete($event->qris_image);
            }
            $data['qris_image'] = $r->file('qris_image')->store('events/qris', $disk);
        } elseif (!$usesQris && $event?->qris_image) {
            Storage::disk($disk)->delete($event->qris_image);
            $data['qris_image'] = null;
        }
    }

    /**
     * Menampilkan halaman kelola peserta event untuk penyedia komunitas (UI-EVT-01).
     * Menampilkan daftar peserta terdaftar, ringkasan per status, filter,
     * status kapasitas, serta kontrol aksi Hadir dan Tidak Hadir.
     */
    public function show(Request $request, Event $event, ?UserLevelService $levelService = null)
    {
        $levelService ??= app(UserLevelService::class);
        $this->authorizeEventOwnership($event);
        $event->syncLifecycleStatus();

        if ((float) $event->registration_fee > 0) {
            DB::transaction(function () use ($event): void {
                $lockedEvent = Event::query()
                    ->whereKey($event->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                app(PaymentService::class)->expireOverdueForEvent($lockedEvent);
            });

            $event->refresh();
        }

        // Ringkasan jumlah per status dalam SATU query agregat (tanpa N+1)
        $rawCounts = Participant::where('participatable_type', Event::class)
            ->where('participatable_id', $event->id)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $statusCounts = [
            'total'           => (int) $rawCounts->sum(),
            'registered'      => (int) ($rawCounts['registered'] ?? 0),
            'attended'        => (int) ($rawCounts['attended'] ?? 0),
            'no_show'         => (int) ($rawCounts['no_show'] ?? 0),
            'waiting_payment' => (int) ($rawCounts['waiting_payment'] ?? 0),
            'waiting_list'    => (int) ($rawCounts['waiting_list'] ?? 0),
            'cancelled'       => (int) ($rawCounts['cancelled'] ?? 0),
        ];

        // Validasi filter status (hanya nilai status yang diizinkan)
        $allowedStatuses = ['registered', 'attended', 'no_show', 'waiting_payment', 'waiting_list', 'cancelled'];
        $filterStatus = $request->query('status');
        if (!in_array($filterStatus, $allowedStatuses, true)) {
            $filterStatus = null;
        }
        $participantSearch = trim((string) $request->query('search', ''));

        $level5MinPoints = (int) config('points.levels.5.min_points', 2000);
        $isPaidEvent = (float) $event->registration_fee > 0;

        // Query peserta: privasi ketat (hanya id, name, avatar, total_points untuk hitung level),
        // muat relasi pembayaran untuk event berbayar, prioritaskan peserta Level 5 paling atas,
        // lalu urut participants.registered_at desc, paginasi 20
        $participantRelations = [
            'user' => function ($q) {
                $q->select('id', 'name', 'avatar', 'total_points');
            },
            'attendance' => function ($q) {
                $q->select('id', 'participant_id', 'check_in_at', 'method');
            },
        ];
        if ($isPaidEvent) {
            $participantRelations['payments'] = fn($q) => $q
                ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
                ->orderByDesc('id');
        }

        $participantsQuery = $event->participants()
            ->leftJoin('users', 'participants.user_id', '=', 'users.id')
            ->select('participants.*')
            ->with($participantRelations)
            ->orderByRaw('CASE WHEN COALESCE(users.total_points, 0) >= ? THEN 0 ELSE 1 END ASC', [$level5MinPoints])
            ->orderBy('participants.registered_at', 'desc');

        if ($filterStatus !== null) {
            $participantsQuery->where('participants.status', $filterStatus);
        }

        if ($participantSearch !== '') {
            $participantsQuery->whereRaw('LOWER(users.name) LIKE ?', ['%' . mb_strtolower($participantSearch) . '%']);
        }

        $participants = $participantsQuery->paginate(20)->withQueryString();

        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $eventSeatsTaken = $event->seatsTaken();
        $approvalCapacityAvailable = $event->capacity === null || $eventSeatsTaken <= $event->capacity;
        $paymentDisplay = $participants->getCollection()->mapWithKeys(function ($participant) use ($isPaidEvent, $now, $approvalCapacityAvailable): array {
            $payment = $isPaidEvent ? $participant->payments->first() : null;
            $deadline = $payment?->expires_at;
            $deadlineIsRelevant = $payment
                && $deadline
                && (
                    ($participant->status === 'waiting_payment'
                        && in_array($payment->status, [Payment::STATUS_AWAITING_PROOF, Payment::STATUS_REJECTED], true))
                    || $payment->status === Payment::STATUS_EXPIRED
                );
            $deadlineText = $deadlineIsRelevant
                ? $deadline->copy()->timezone(config('app.timezone', 'Asia/Jakarta'))->locale('id')->translatedFormat('d M Y, H:i') . ' WIB'
                : null;
            $remainingLabel = null;

            if (
                $payment
                && in_array($payment->status, [Payment::STATUS_AWAITING_PROOF, Payment::STATUS_REJECTED], true)
                && $participant->status === 'waiting_payment'
                && $deadline
            ) {
                $remainingMinutes = max(0, (int) ceil(($deadline->getTimestamp() - $now->getTimestamp()) / 60));
                if ($remainingMinutes < 1) {
                    $remainingLabel = 'Kurang dari 1 menit';
                } else {
                    $hours = intdiv($remainingMinutes, 60);
                    $minutes = $remainingMinutes % 60;
                    $remainingLabel = 'Sisa ' . ($hours > 0 ? $hours . ' jam' : '')
                        . ($hours > 0 && $minutes > 0 ? ' ' : '')
                        . ($minutes > 0 ? $minutes . ' menit' : '');
                }
            }

            $paymentExpired = $payment?->status === Payment::STATUS_EXPIRED;
            $reviewExpiredAndReleased = $payment?->status === Payment::STATUS_PROOF_UPLOADED
                && $participant->status === 'cancelled'
                && $payment->isReviewSlaExpired();

            return [$participant->id => [
                'payment' => $payment,
                'deadline' => $deadlineText,
                'remaining' => $remainingLabel,
                'slot_released_message' => $paymentExpired
                    ? 'Waktu pembayaran habis, slot sudah dilepas.'
                    : ($reviewExpiredAndReleased ? 'Waktu pemeriksaan habis, slot sudah dilepas.' : null),
                'can_approve' => $payment?->status === Payment::STATUS_PROOF_UPLOADED
                    && $participant->status === 'waiting_payment'
                    && $approvalCapacityAvailable,
            ]];
        });

        $participantUserIds = $participants->getCollection()->pluck('user_id')->filter()->unique()->values();
        $activeBlocks = $participantUserIds->isEmpty()
            ? collect()
            : CommunityBlock::query()
                ->where('community_id', $event->community_id)
                ->whereIn('user_id', $participantUserIds)
                ->active()
                ->get(['user_id', 'blocked_until'])
                ->keyBy('user_id');
        $participantBlockDisplay = $participants->getCollection()->mapWithKeys(function ($participant) use ($activeBlocks): array {
            $block = $activeBlocks->get($participant->user_id);

            return [$participant->id => [
                'is_blocked' => $block !== null,
                'label' => $block
                    ? ($block->isPermanent()
                        ? 'Diblokir tanpa batas waktu (blokir lama).'
                        : 'Diblokir sampai ' . $block->blockedUntilFormatted() . ' WIB')
                    : null,
            ]];
        });

        $participantLevels = $participants->getCollection()->mapWithKeys(function ($p) use ($levelService) {
            return [$p->id => $levelService->levelFromPoints((int) ($p->user->total_points ?? 0))];
        });

        // Nilai kapasitas dari helper model Event (bukan perhitungan di Blade)
        $capacity = [
            'filled'     => $eventSeatsTaken,
            'remaining'  => $event->remainingSeats(),
            'is_full'    => $event->isFull(),
            'percentage' => $event->fillPercentage(),
            'limit'      => $event->capacity,
        ];
        $canDeleteEvent = $event->status === 'draft' || $statusCounts['total'] === 0;
        $parsed = $this->parseEventFields($event);

        // Flag jendela waktu dari Event::attendanceWindow() (read-only)
        $window = $event->attendanceWindow();
        $isCheckinOpen = false;
        $isNoshowOpen = false;
        $windowMessage = null;

        if ($window) {
            $tz = $window['timezone'];
            $now = Carbon::now($tz);
            $tzLabel = $event->timezoneLabel();

            $isCheckinOpen = $now->between($window['checkin_start'], $window['checkin_end']);
            $isNoshowOpen = $now->between($window['noshow_start'], $window['noshow_end']);

            if ($now->lt($window['checkin_start'])) {
                $windowMessage = 'Presensi manual belum dibuka. Dibuka mulai pukul ' . $window['checkin_start']->format('H:i') . ' ' . $tzLabel . ' (30 menit sebelum acara).';
            } elseif ($now->gt($window['checkin_end'])) {
                $windowMessage = 'Batas waktu presensi manual event telah berakhir pada ' . $window['checkin_end']->format('H:i') . ' ' . $tzLabel . '.';
            }
        } else {
            $windowMessage = 'Jadwal pelaksanaan event belum ditentukan secara lengkap.';
        }

        $isActionable = in_array($event->status, ['published', 'registration_closed', 'ongoing', 'completed'], true)
            && $event->is_active
            && !$event->trashed();

        $windowInfo = [
            'has_window'      => $window !== null,
            'is_checkin_open' => $isCheckinOpen,
            'is_noshow_open'  => $isNoshowOpen,
            'is_actionable'   => $isActionable,
            'message'         => $windowMessage,
            'timezone_label'  => $event->timezoneLabel(),
        ];

        return view('penyedia-komunitas.events.show_event', compact(
            'event',
            'participants',
            'participantLevels',
            'paymentDisplay',
            'participantBlockDisplay',
            'statusCounts',
            'filterStatus',
            'capacity',
            'isPaidEvent',
            'canDeleteEvent',
            'windowInfo',
            'participantSearch',
            'parsed'
        ));
    }

    public function manage(Request $request, Event $event)
    {
        return $this->show($request, $event);
    }

    /**
     * Memproses absensi manual (Hadir) untuk peserta event oleh penyedia komunitas.
     * Menggunakan AttendanceService untuk mencatat kehadiran dan poin.
     * Guard status: hanya memvalidasi keanggotaan event (participatable_type/id).
     * Semua aturan status peserta dan jendela waktu diserahkan ke AttendanceService.
     */
    public function checkinManual(
        Request $request,
        Event $event,
        Participant $participant,
        AttendanceService $attendanceService
    ) {
        $this->authorizeEventOwnership($event);

        // Pre-check: peserta harus benar-benar milik event ini (diperlukan untuk keamanan)
        if ($participant->participatable_type !== Event::class || (int) $participant->participatable_id !== (int) $event->id) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'wrong_session',
                    'message' => 'Peserta tidak terdaftar pada event ini.',
                ], 422);
            }
            return back()->with('error', 'Peserta tidak terdaftar pada event ini.');
        }

        // Semua validasi status (registered, no_show, attended, waiting_*, cancelled)
        // dan jendela waktu diserahkan ke AttendanceService::checkIn()

        try {
            $result = $attendanceService->checkIn($participant, Auth::user(), 'manual');

            $user = $result['user'] ?? $participant->user;
            $avatarUrl = null;
            if ($user && $user->avatar) {
                $avatarUrl = Str::startsWith($user->avatar, ['http://', 'https://'])
                    ? $user->avatar
                    : Storage::url($user->avatar);
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Check-in manual untuk {$user->name} berhasil.",
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'avatar' => $avatarUrl,
                    ],
                    'check_in_at' => $result['check_in_at_formatted'] ?? null,
                    'points_awarded' => $result['points_awarded'] ?? false,
                    'points_amount' => $result['points_amount'] ?? 0,
                    'total_points' => $result['total_points'] ?? (int) ($user->total_points ?? 0),
                ]);
            }

            $msg = "Check-in manual untuk {$user->name} berhasil dicatat!";
            if (!empty($result['points_awarded'])) {
                $msg .= " (+{$result['points_amount']} Poin)";
            }
            return back()->with('success', $msg);
        } catch (CheckinException $e) {
            $httpStatus = $this->checkinExceptionToHttpStatus($e->getErrorCode());
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_code' => $e->getErrorCode(),
                    'message' => $e->getMessage(),
                ], $httpStatus);
            }
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal memproses aksi check-in/no-show event', [
                'event_id' => $event->id,
                'participant_id' => $participant->id,
                'error' => $e->getMessage(),
            ]);
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'system_error',
                    'message' => 'Terjadi kesalahan sistem. Silakan coba lagi.',
                ], 500);
            }
            return back()->with('error', 'Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    /**
     * Memproses penandaan Tidak Hadir (no_show) untuk peserta event oleh penyedia komunitas.
     * Guard status: hanya memvalidasi keanggotaan event (participatable_type/id).
     * Semua aturan status peserta (termasuk idempoten no_show, tolak attended)
     * dan jendela waktu diserahkan ke AttendanceService::markNoShow().
     */
    public function markNoShow(
        Request $request,
        Event $event,
        Participant $participant,
        AttendanceService $attendanceService
    ) {
        $this->authorizeEventOwnership($event);

        // Pre-check: peserta harus benar-benar milik event ini (diperlukan untuk keamanan)
        if ($participant->participatable_type !== Event::class || (int) $participant->participatable_id !== (int) $event->id) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'wrong_session',
                    'message' => 'Peserta tidak terdaftar pada event ini.',
                ], 422);
            }
            return back()->with('error', 'Peserta tidak terdaftar pada event ini.');
        }

        // Semua validasi status (registered, no_show idempoten, attended ditolak, waiting_*, cancelled)
        // dan jendela waktu diserahkan ke AttendanceService::markNoShow()

        try {
            $result = $attendanceService->markNoShow($participant, Auth::user());
            $user = $result['user'] ?? $participant->user;
            $message = $result['message'] ?? "Peserta {$user->name} berhasil ditandai Tidak Hadir.";

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                ]);
            }
            return back()->with('success', $message);
        } catch (CheckinException $e) {
            $httpStatus = $this->checkinExceptionToHttpStatus($e->getErrorCode());
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_code' => $e->getErrorCode(),
                    'message' => $e->getMessage(),
                ], $httpStatus);
            }
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal memproses aksi check-in/no-show event', [
                'event_id' => $event->id,
                'participant_id' => $participant->id,
                'error' => $e->getMessage(),
            ]);
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'system_error',
                    'message' => 'Terjadi kesalahan sistem. Silakan coba lagi.',
                ], 500);
            }
            return back()->with('error', 'Terjadi kesalahan sistem. Silakan coba lagi.');
        }
    }

    /**
     * Memetakan kode galat CheckinException ke status HTTP yang sesuai.
     * Kode yang tidak dikenal menghasilkan 422 (bukan 500).
     */
    protected function checkinExceptionToHttpStatus(string $errorCode): int
    {
        return match ($errorCode) {
            'forbidden'            => 403,
            'blocked'              => 403,
            'wrong_session'        => 422,
            'invalid_event_time'   => 422,
            'outside_window'       => 422,
            'not_registered'       => 409,
            'already_checked_in'   => 409,
            'cannot_mark_no_show'  => 409,
            'session_cancelled'    => 409,
            default                => 422,
        };
    }

    /**
     * Blokir peserta event dari komunitas selama 1 hari (tidak membatalkan pendaftaran event yang sudah ada).
     */
    public function blockParticipant(Request $request, Event $event, Participant $participant)
    {
        $this->authorizeEventOwnership($event);

        if ($participant->participatable_type !== Event::class || (int) $participant->participatable_id !== (int) $event->id) {
            abort(404);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = filled($validated['reason'] ?? null)
            ? trim($validated['reason'])
            : 'Diblokir oleh pengelola komunitas.';

        $community = $event->community;
        $userId = $participant->user_id;

        DB::transaction(function () use ($community, $userId, $reason): void {
            $block = CommunityBlock::where('community_id', $community->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            $oldValues = $block ? [
                'blocked_by' => $block->blocked_by,
                'reason' => $block->reason,
                'blocked_until' => $block->blocked_until?->toIso8601String(),
            ] : null;

            if (! $block) {
                $block = new CommunityBlock();
                $block->community_id = $community->id;
                $block->user_id = $userId;
            }

            $block->blocked_by = Auth::id();
            $block->reason = $reason;
            $block->blocked_until = now()->addDay();
            $block->save();

            AuditLogger::record('community.participant_blocked', $block, $oldValues, [
                'community_id' => $community->id,
                'user_id' => $userId,
                'reason' => $block->reason,
                'blocked_until' => $block->blocked_until?->toIso8601String(),
                'source' => 'event',
            ]);
        });

        return back()->with('success', 'Pengguna berhasil diblokir selama 1 hari dari komunitas ini. Pendaftaran event yang sudah ada tidak dibatalkan.');
    }
}
