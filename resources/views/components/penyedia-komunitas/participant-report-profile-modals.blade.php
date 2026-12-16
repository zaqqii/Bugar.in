@php
    $reportTargetId = old('report_target_user_id');
    $reportTargetName = old('report_target_name', 'peserta');
    $reopenReportModal = is_numeric($reportTargetId);
    $reportFormAction = route('penyedia-komunitas.laporan.peserta.store', is_numeric($reportTargetId) ? (int) $reportTargetId : 0);
@endphp

<div x-data="{
        reportOpen: @js($reopenReportModal),
        reportErrorsVisible: @js($reopenReportModal),
        reportSending: false,
        reportName: @js($reportTargetName),
        reportReason: @js(old('reason', '')),
        reportDescription: @js(old('description', '')),
        reportEvidenceUrl: @js(old('evidence_url', '')),
        openReport(detail) {
            this.reportName = detail.name;
            this.reportReason = '';
            this.reportDescription = '';
            this.reportEvidenceUrl = '';
            this.reportSending = false;
            this.reportErrorsVisible = false;
            this.$refs.reportForm.querySelector('[name="reason"]').value = '';
            this.$refs.reportForm.querySelector('[name="description"]').value = '';
            this.$refs.reportForm.querySelector('[name="evidence_url"]').value = '';
            this.$refs.reportForm.querySelector('[name="evidence_images[]"]').value = '';
            this.$refs.reportForm.action = detail.url;
            this.$refs.reportTargetId.value = detail.id;
            this.$refs.reportTargetName.value = detail.name;
            this.reportOpen = true;
        }
    }"
    @provider-participant-report.window="openReport($event.detail)"
    class="contents">

    {{-- Form laporan peserta --}}
    <div x-show="reportOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-950/60 p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="participant-report-title">
        <div class="mx-auto my-4 w-full max-w-2xl overflow-hidden rounded-2xl border border-rose-100 bg-white shadow-2xl sm:my-10">
            <div class="flex items-start justify-between gap-4 border-b border-rose-100 bg-rose-50/70 px-4 py-4 sm:px-6">
                <div class="min-w-0">
                    <p class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-rose-600">Laporan Peserta</p>
                    <h2 id="participant-report-title" class="mt-1 break-words text-lg font-extrabold text-slate-900">Laporkan <span x-text="reportName"></span></h2>
                </div>
                <button type="button" @click="if (!reportSending) reportOpen = false" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-700 hover:bg-rose-100" aria-label="Tutup formulir">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form x-ref="reportForm" method="POST" action="{{ $reportFormAction }}" enctype="multipart/form-data" @submit="if (reportSending) { $event.preventDefault(); } else { reportSending = true; }" class="space-y-4 p-4 sm:p-6">
                @csrf
                <input x-ref="reportTargetId" type="hidden" name="report_target_user_id" value="{{ old('report_target_user_id') }}">
                <input x-ref="reportTargetName" type="hidden" name="report_target_name" value="{{ old('report_target_name') }}">

                <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs leading-relaxed text-rose-900">
                    Laporan akan ditinjau oleh admin. Identitas Anda tidak ditampilkan kepada peserta yang dilaporkan.
                </div>

                @if($errors->any() && is_numeric($reportTargetId))
                    <div x-show="reportErrorsVisible" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                        <p class="font-bold">Laporan belum dapat dikirim.</p>
                        <ul class="mt-1 list-inside list-disc space-y-1">
                            @foreach($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @error('report')<p x-show="reportErrorsVisible" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ $message }}</p>@enderror

                <div>
                    <label for="participant-report-reason" class="mb-1.5 block text-xs font-bold text-slate-700">Alasan laporan</label>
                    <select id="participant-report-reason" name="reason" x-model="reportReason" required class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-100">
                        <option value="">Pilih alasan</option>
                        @foreach(\App\Http\Controllers\User\ReportController::USER_REASONS as $reason)
                            <option value="{{ $reason }}">{{ $reason }}</option>
                        @endforeach
                    </select>
                    @error('reason')<p x-show="reportErrorsVisible" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                </div>

                <div>
                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-1">
                        <label for="participant-report-description" class="text-xs font-bold text-slate-700">Kronologi</label>
                        <span class="text-[11px] text-slate-500"><span x-text="Array.from(reportDescription).length"></span>/1500 karakter · minimal 15</span>
                    </div>
                    <textarea id="participant-report-description" name="description" x-model="reportDescription" required minlength="15" maxlength="1500" rows="5" placeholder="Jelaskan kejadian yang ingin dilaporkan..." class="w-full resize-y rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-100"></textarea>
                    @error('description')<p x-show="reportErrorsVisible" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="participant-report-evidence-url" class="mb-1.5 block text-xs font-bold text-slate-700">Tautan bukti (opsional)</label>
                    <input id="participant-report-evidence-url" type="url" name="evidence_url" x-model="reportEvidenceUrl" maxlength="500" placeholder="https://..." class="min-h-11 w-full min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-100">
                    @error('evidence_url')<p x-show="reportErrorsVisible" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="participant-report-evidence-files" class="mb-1.5 block text-xs font-bold text-slate-700">Berkas bukti (opsional)</label>
                    <input id="participant-report-evidence-files" type="file" name="evidence_images[]" accept="image/jpeg,image/png,image/jpg,image/webp" multiple class="block min-h-11 w-full min-w-0 rounded-xl border border-slate-200 bg-white text-xs text-slate-700 file:mr-3 file:min-h-10 file:border-0 file:bg-rose-50 file:px-3 file:font-bold file:text-rose-700">
                    <p class="mt-1 text-[11px] leading-relaxed text-slate-500">Maksimal 5 gambar JPEG, JPG, PNG, atau WEBP; ukuran setiap berkas maksimal 2 MB.</p>
                    @error('evidence_images')<p x-show="reportErrorsVisible" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                    @error('evidence_images.*')<p x-show="reportErrorsVisible" class="mt-1 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" @click="if (!reportSending) reportOpen = false" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" :disabled="reportSending" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-rose-600 px-5 py-2 text-sm font-bold text-white transition hover:bg-rose-700 disabled:cursor-wait disabled:opacity-60">
                        <span x-show="!reportSending">Kirim Laporan</span>
                        <span x-show="reportSending">Mengirim...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
