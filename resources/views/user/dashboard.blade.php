@extends('layouts.user')

@section('title', 'Dashboard Pengguna - Bugar.in')

@section('content')
    <div x-data="{
        filterCategory: '',
        filterCity: '',
        searchQuery: '',
        komunitasSubTab: 'komunitas', // 'komunitas' | 'jadwal'
        agendaItems: @js($agendaItems),
        joinedScheduleIds: @js($joinedScheduleIds),
        scheduleDetailModalOpen: false,
        modalScheduleItem: null,
        openScheduleDetail(item) {
            if (!item) return;
            this.modalScheduleItem = { ...item };
            this.scheduleDetailModalOpen = true;
            if (item.kind === 'schedule') {
                const sId = item.raw_id || item.id.replace('schedule-', '');
                fetch(`/user/schedules/${sId}/availability`)
                    .then(res => res.json())
                    .then(res => {
                        if (this.modalScheduleItem) {
                            this.modalScheduleItem.filled = res.registered_count;
                            this.modalScheduleItem.remaining = res.remaining;
                            this.modalScheduleItem.capacity = res.capacity;
                            this.modalScheduleItem.is_full = res.is_full;
                        }
                    })
                    .catch(() => {});
            }
        },
        agendaView: 'calendar',
        agendaTypeFilter: 'all',
        agendaCommunityFilter: 'all',
        agendaScheduleFilter: 'all', // 'all' | 'popular' | 'mine'
        agendaSearchQuery: '',
        eventSearchQuery: '',
        agendaMonth: new Date(new Date().getFullYear(), new Date().getMonth(), 1),
        agendaSelectedDate: new Date().toLocaleDateString('sv-SE'),
        agendaSelectedId: null,
        userParticipantKeys: @js($userParticipants->keys()->values() ?? collect()),

        agendaDateKey(date) {
            return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        },
        agendaCalendarCells() {
            const first = new Date(this.agendaMonth.getFullYear(), this.agendaMonth.getMonth(), 1);
            const start = new Date(first);
            start.setDate(first.getDate() - ((first.getDay() + 6) % 7));
            return Array.from({ length: 42 }, (_, index) => {
                const date = new Date(start);
                date.setDate(start.getDate() + index);
                return date;
            });
        },
        agendaMatchesFilters(item) {
            if (this.agendaSearchQuery && this.agendaSearchQuery.trim() !== '') {
                const q = this.agendaSearchQuery.trim().toLowerCase();
                const hay = `${item.title || ''} ${item.community || ''} ${item.location || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            if (this.agendaTypeFilter !== 'all' && item.type !== this.agendaTypeFilter) return false;
            if (this.agendaCommunityFilter !== 'all' && item.community !== this.agendaCommunityFilter) return false;
            if (this.agendaScheduleFilter === 'mine') {
                return this.isJoinedItem(item);
            }
            if (this.agendaScheduleFilter === 'popular') {
                return (item.capacity > 0 && (item.filled / item.capacity) >= 0.5) || item.filled >= 5;
            }
            return true;
        },
        agendaForDate(date) {
            const key = this.agendaDateKey(date);
            return this.agendaItems.filter(item => this.agendaMatchesFilters(item) && item.date === key);
        },
        get agendaSelectedItem() {
            return this.agendaItems.find(item => item.id === this.agendaSelectedId && this.agendaMatchesFilters(item)) ||
                this.agendaForDate(new Date(`${this.agendaSelectedDate}T00:00:00`))[0] || null;
        },
        agendaSelectDate(date) {
            this.agendaSelectedDate = this.agendaDateKey(date);
            const firstItem = this.agendaForDate(date)[0];
            this.agendaSelectedId = firstItem ? firstItem.id : null;
        },
        agendaShiftMonth(amount) {
            this.agendaMonth = new Date(this.agendaMonth.getFullYear(), this.agendaMonth.getMonth() + amount, 1);
        },
        get agendaCommunities() {
            return [...new Set(this.agendaItems.map(item => item.community))];
        },
        get agendaUpcoming() {
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const upcoming = [];
            for (let offset = 0; offset < 60; offset++) {
                const date = new Date(today);
                date.setDate(today.getDate() + offset);
                this.agendaForDate(date).forEach(item => upcoming.push({ ...item, occurrenceDate: this.agendaDateKey(date) }));
            }
            return upcoming;
        },
        get agendaGroupedUpcoming() {
            const groups = [];
            const map = {};
            this.agendaUpcoming.forEach(item => {
                const key = item.occurrenceDate;
                if (!map[key]) {
                    const label = new Date(`${key}T00:00:00`).toLocaleDateString('id-ID', {
                        weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
                    });
                    map[key] = { date: key, dateLabel: label, items: [] };
                    groups.push(map[key]);
                }
                map[key].items.push(item);
            });
            return groups;
        },
        isJoinedItem(item) {
            if (!item) return false;
            if (item.kind === 'schedule') {
                const sId = parseInt(item.raw_id || item.id.replace('schedule-', ''));
                return this.joinedScheduleIds.includes(sId);
            }
            const realId = item.id.replace('event-', '');
            return this.userParticipantKeys.includes(`App\\Models\\Event-${realId}`);
        },
        leaderboardCategory: @js($leaderboard['default_category'] ?? null),
        activityDetailModalOpen: false,
        selectedMembershipDetail: null,
        joinedActivitiesByCommunity: @js($joinedActivitiesByCommunity),
        openMembershipDetail(communityId, communityName, sportCategory, city, membershipStatus) {
            const activities = this.joinedActivitiesByCommunity[communityId] || [];
            this.selectedMembershipDetail = {
                communityId,
                communityName,
                sportCategory,
                city,
                membershipStatus,
                activities,
                activeCount: activities.filter(a => a.is_active_session).length,
                attendedCount: activities.filter(a => a.status_raw === 'attended').length,
            };
            this.activityDetailModalOpen = true;
        },
        leaderboardData: @js($leaderboard),
        leaderboardFailedAvatars: {},
        get leaderboardCategories() {
            return this.leaderboardData?.categories || [];
        },
        get leaderboardActiveSport() {
            return this.leaderboardCategories.find(c => c.key === this.leaderboardCategory) || this.leaderboardCategories[0] || null;
        },
        get leaderboardEntries() {
            return this.leaderboardActiveSport?.entries || [];
        },
        get leaderboardTopThree() {
            return this.leaderboardEntries.slice(0, 3);
        },
        get leaderboardViewer() {
            return this.leaderboardActiveSport?.viewer || null;
        },
        leaderboardInitials(name) {
            return (name || 'P').trim().split(/\s+/).map(part => part[0] || '').slice(0, 2).join('').toUpperCase() || 'P';
        },

        // BMI Calculator state & Kemenkes RI gender-aware logic
        bmiHeight: 170,
        bmiWeight: 65,
        bmiGender: 'l',
        bmiAge: 24,
        bmiSavedFlash: false,
        bmiHistory: (() => {
            try { return JSON.parse(localStorage.getItem('bugarin_bmi_history_v1') || '[]'); } catch (e) { return []; }
        })(),

        bmiBlockInvalidKeys(event, allowDecimal = true) {
            if (['-', '+', 'e', 'E'].includes(event.key)) {
                event.preventDefault();
                return;
            }
            if (!allowDecimal && ['.', ','].includes(event.key)) {
                event.preventDefault();
            }
        },

        bmiSanitizeField(field, event, allowDecimal = true) {
            let raw = event && event.target ? String(event.target.value) : String(this[field] ?? '');
            if (raw.includes('-')) {
                raw = raw.replace(/-/g, '');
                if (event && event.target) event.target.value = raw;
            }
            if (raw === '') {
                this[field] = '';
                return;
            }
            const parsed = allowDecimal ? parseFloat(raw) : parseInt(raw, 10);
            if (Number.isNaN(parsed)) {
                this[field] = '';
                return;
            }
            this[field] = parsed < 0 ? Math.abs(parsed) : parsed;
        },

        bmiStep(field, delta, min, max, decimals = 0) {
            const raw = parseFloat(this[field]);
            const current = (Number.isNaN(raw) || raw <= 0) ? min : raw;
            const clamped = Math.min(max, Math.max(min, current + delta));
            this[field] = Number(clamped.toFixed(decimals));
        },

        bmiResetDefault() {
            if (this.bmiGender === 'l') {
                this.bmiHeight = 170;
                this.bmiWeight = 65;
                this.bmiAge = 24;
            } else {
                this.bmiHeight = 160;
                this.bmiWeight = 54;
                this.bmiAge = 24;
            }
        },

        get bmiErrors() {
            const hRaw = this.bmiHeight;
            const wRaw = this.bmiWeight;
            const aRaw = this.bmiAge;
            const h = Number(hRaw);
            const w = Number(wRaw);
            const a = Number(aRaw);

            let height = '';
            if (hRaw === '' || hRaw === null || Number.isNaN(h)) {
                height = 'Tinggi badan wajib diisi (50–250 cm).';
            } else if (h <= 0) {
                height = 'Tinggi badan tidak boleh 0 atau minus.';
            } else if (h < 50 || h > 250) {
                height = 'Tinggi badan harus antara 50 hingga 250 cm.';
            }

            let weight = '';
            if (wRaw === '' || wRaw === null || Number.isNaN(w)) {
                weight = 'Berat badan wajib diisi (10–300 kg).';
            } else if (w <= 0) {
                weight = 'Berat badan tidak boleh 0 atau minus.';
            } else if (w < 10 || w > 300) {
                weight = 'Berat badan harus antara 10 hingga 300 kg.';
            }

            let age = '';
            if (aRaw === '' || aRaw === null || Number.isNaN(a)) {
                age = 'Usia wajib diisi (10–100 tahun).';
            } else if (a <= 0) {
                age = 'Usia tidak boleh 0 atau minus.';
            } else if (a < 10 || a > 100) {
                age = 'Usia harus antara 10 hingga 100 tahun.';
            }

            return { height, weight, age };
        },

        get bmiIsValid() {
            return !this.bmiErrors.height && !this.bmiErrors.weight && !this.bmiErrors.age;
        },

        get bmiIsUnder18() {
            return !this.bmiErrors.age && Number(this.bmiAge) < 18;
        },

        get bmiThresholds() {
            if (this.bmiGender === 'p') {
                return {
                    genderLabel: 'Perempuan',
                    underMax: 17.0,
                    normalMin: 17.0,
                    normalMax: 23.0,
                    overMax: 27.0,
                    underText: '< 17.0',
                    normalText: '17.0 – 23.0',
                    overText: '23.1 – 27.0',
                    obeseText: '> 27.0',
                    waistLimit: '< 80 cm',
                    brocaFormulaText: '(TB - 100) - 15%',
                };
            }
            return {
                genderLabel: 'Laki-laki',
                underMax: 18.0,
                normalMin: 18.0,
                normalMax: 25.0,
                overMax: 27.0,
                underText: '< 18.0',
                normalText: '18.0 – 25.0',
                overText: '25.1 – 27.0',
                obeseText: '> 27.0',
                waistLimit: '< 90 cm',
                brocaFormulaText: '(TB - 100) - 10%',
            };
        },

        get bmiNumeric() {
            if (!this.bmiIsValid) return null;
            const h = Number(this.bmiHeight) / 100;
            const w = Number(this.bmiWeight);
            if (h <= 0 || w <= 0) return null;
            return Number((w / (h * h)).toFixed(1));
        },

        get bmiValue() {
            return this.bmiNumeric === null ? '--' : this.bmiNumeric.toFixed(1);
        },

        get bmiCategory() {
            const v = this.bmiNumeric;
            if (v === null) {
                return {
                    key: 'invalid',
                    label: 'Periksa Input',
                    color: 'text-slate-600',
                    bg: 'bg-slate-100',
                    border: 'border-slate-200',
                    desc: 'Pastikan tinggi badan, berat badan, dan usia bernilai lebih dari 0 sesuai rentang yang ditentukan.',
                };
            }
            const t = this.bmiThresholds;
            if (v < t.underMax) {
                return {
                    key: 'kurus',
                    label: 'Kurus (Underweight)',
                    color: 'text-amber-700',
                    bg: 'bg-amber-50',
                    border: 'border-amber-200',
                    desc: this.bmiGender === 'l'
                        ? 'IMT di bawah batas normal pria Kemenkes (< 18.0). Fokus pada surplus kalori bergizi seimbang dan latihan beban penguatan otot.'
                        : 'IMT di bawah batas normal wanita Kemenkes (< 17.0). Tingkatkan asupan protein, lemak sehat, dan latihan kekuatan bertahap.',
                };
            }
            if (v <= t.normalMax) {
                return {
                    key: 'normal',
                    label: 'Normal (Ideal)',
                    color: 'text-emerald-700',
                    bg: 'bg-emerald-50',
                    border: 'border-emerald-200',
                    desc: this.bmiGender === 'l'
                        ? 'Bagus! IMT Anda berada dalam rentang ideal pria standar Kemenkes (18.0 – 25.0). Pertahankan dengan rutin berolahraga.'
                        : 'Bagus! IMT Anda berada dalam rentang ideal wanita standar Kemenkes (17.0 – 23.0). Pertahankan pola makan seimbang dan aktivitas fisik rutin.',
                };
            }
            if (v <= t.overMax) {
                return {
                    key: 'gemuk',
                    label: 'Gemuk (Overweight)',
                    color: 'text-orange-700',
                    bg: 'bg-orange-50',
                    border: 'border-orange-200',
                    desc: this.bmiGender === 'l'
                        ? 'IMT berada di kategori kegemukan pria (25.1 – 27.0). Kombinasikan latihan kardio teratur dan defisit kalori ringan.'
                        : 'IMT berada di kategori kegemukan wanita (23.1 – 27.0). Tingkatkan aktivitas aerobik rutin dan atur porsi karbohidrat serta gula.',
                };
            }
            return {
                key: 'obesitas',
                label: 'Obesitas',
                color: 'text-red-700',
                bg: 'bg-red-50',
                border: 'border-red-200',
                desc: 'IMT melebihi 27.0 (Obesitas standar Kemenkes). Disarankan memulai latihan low-impact bertahap dan berkonsultasi dengan tenaga medis atau ahli gizi.',
            };
        },

        get idealWeightBounds() {
            if (this.bmiErrors.height) return null;
            const h = Number(this.bmiHeight) / 100;
            const t = this.bmiThresholds;
            return {
                min: Number((t.normalMin * h * h).toFixed(1)),
                max: Number((t.normalMax * h * h).toFixed(1)),
            };
        },

        get idealWeightRange() {
            if (!this.idealWeightBounds) return '-';
            return `${this.idealWeightBounds.min.toFixed(1)} – ${this.idealWeightBounds.max.toFixed(1)} kg`;
        },

        get brocaIdealWeight() {
            if (this.bmiErrors.height) return '-';
            const tb = Number(this.bmiHeight);
            if (tb < 110) {
                if (!this.idealWeightBounds) return '-';
                return ((this.idealWeightBounds.min + this.idealWeightBounds.max) / 2).toFixed(1) + ' kg';
            }
            if (this.bmiGender === 'l') {
                const val = tb < 160 ? (tb - 100) : (tb - 100) * 0.9;
                return val.toFixed(1) + ' kg';
            }
            const val = tb < 150 ? (tb - 100) : (tb - 100) * 0.85;
            return val.toFixed(1) + ' kg';
        },

        get bmiWeightDelta() {
            if (!this.bmiIsValid || !this.idealWeightBounds) return null;
            const w = Number(this.bmiWeight);
            const { min, max } = this.idealWeightBounds;
            if (w < min) {
                return { tone: 'amber', text: `Perlu naik sekitar +${(min - w).toFixed(1)} kg untuk masuk batas ideal` };
            }
            if (w > max) {
                return { tone: 'orange', text: `Perlu turun sekitar -${(w - max).toFixed(1)} kg untuk masuk batas ideal` };
            }
            return { tone: 'emerald', text: 'Berat badan sudah berada di rentang ideal Kemenkes' };
        },

        get bmiWaterRecommendation() {
            const age = Number(this.bmiAge) || 24;
            if (this.bmiGender === 'l') {
                if (age < 13) return '~ 1.85 L / hari (± 8 gelas)';
                if (age <= 15) return '~ 2.1 L / hari (± 9 gelas)';
                if (age <= 18) return '~ 2.3 L / hari (± 9–10 gelas)';
                if (age <= 64) return '~ 2.5 L / hari (± 10 gelas)';
                return '~ 1.8 L / hari (± 7–8 gelas)';
            }
            if (age < 13) return '~ 1.85 L / hari (± 8 gelas)';
            if (age <= 18) return '~ 2.1 L / hari (± 8–9 gelas)';
            if (age <= 64) return '~ 2.35 L / hari (± 9–10 gelas)';
            return '~ 1.55 L / hari (± 6–7 gelas)';
        },

        get bmiGaugeSegments() {
            const t = this.bmiThresholds;
            return {
                kurus: ((t.underMax - 12) / 24) * 100,
                normal: ((t.normalMax - t.underMax) / 24) * 100,
                gemuk: ((t.overMax - t.normalMax) / 24) * 100,
                obesitas: ((36 - t.overMax) / 24) * 100,
            };
        },

        get bmiGaugePercent() {
            if (this.bmiNumeric === null) return 0;
            return Math.max(2, Math.min(98, ((this.bmiNumeric - 12) / 24) * 100));
        },

        saveBmiHistory() {
            if (!this.bmiIsValid || this.bmiNumeric === null) return;
            const entry = {
                id: Date.now(),
                date: new Date().toLocaleDateString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }),
                gender: this.bmiGender,
                genderLabel: this.bmiThresholds.genderLabel,
                height: Number(this.bmiHeight),
                weight: Number(this.bmiWeight),
                age: Number(this.bmiAge),
                bmi: this.bmiNumeric.toFixed(1),
                category: this.bmiCategory.label,
                categoryKey: this.bmiCategory.key,
            };
            this.bmiHistory = [entry, ...this.bmiHistory].slice(0, 5);
            try { localStorage.setItem('bugarin_bmi_history_v1', JSON.stringify(this.bmiHistory)); } catch (e) {}
            this.bmiSavedFlash = true;
            setTimeout(() => { this.bmiSavedFlash = false; }, 2000);
        },

        loadBmiHistory(item) {
            if (!item) return;
            this.bmiGender = item.gender || 'l';
            this.bmiHeight = Number(item.height) || 170;
            this.bmiWeight = Number(item.weight) || 65;
            this.bmiAge = Number(item.age) || 24;
        },

        removeBmiHistory(id) {
            this.bmiHistory = this.bmiHistory.filter(item => item.id !== id);
            try { localStorage.setItem('bugarin_bmi_history_v1', JSON.stringify(this.bmiHistory)); } catch (e) {}
        },

        clearBmiHistory() {
            this.bmiHistory = [];
            try { localStorage.removeItem('bugarin_bmi_history_v1'); } catch (e) {}
        },

        streakMonth: new Date(new Date().getFullYear(), new Date().getMonth(), 1),
        streakSelectedDate: new Date().toLocaleDateString('sv-SE'),
        streakActivityDates: @js($streakActivityDates),
        streakActivities: @js($verifiedActivities),
        streakCalendarCells() {
            const first = new Date(this.streakMonth.getFullYear(), this.streakMonth.getMonth(), 1);
            const start = new Date(first);
            start.setDate(first.getDate() - ((first.getDay() + 6) % 7));
            return Array.from({ length: 42 }, (_, index) => {
                const date = new Date(start);
                date.setDate(start.getDate() + index);
                return date;
            });
        },
        streakActivityOn(date) {
            return this.streakActivityDates.includes(this.agendaDateKey(date));
        },
        streakActivitiesOnSelectedDate() {
            return this.streakActivities.filter(activity => activity.date === this.streakSelectedDate);
        },
        streakShiftMonth(amount) {
            this.streakMonth = new Date(this.streakMonth.getFullYear(), this.streakMonth.getMonth() + amount, 1);
        },

        // --- QR Check-in Modal state ---
        qrOpen: false,
        qrScheduleId: null,
        qrScheduleTitle: '',
        qrToken: null,
        qrExpiresIn: 0,
        qrRotateIn: 0,
        qrCheckedIn: false,
        qrCheckedAt: '',
        qrPointsAwarded: 0,
        qrCurrentStreak: 0,
        qrLoading: false,
        qrError: '',
        _qrTimerRef: null,
        _qrPollRef: null,
        _qrRotateRef: null,

        qrOpenModal(scheduleId, scheduleTitle) {
            this.qrScheduleId = scheduleId;
            this.qrScheduleTitle = scheduleTitle;
            this.qrToken = null;
            this.qrExpiresIn = 0;
            this.qrRotateIn = 0;
            this.qrCheckedIn = false;
            this.qrCheckedAt = '';
            this.qrPointsAwarded = 0;
            this.qrCurrentStreak = 0;
            this.qrLoading = true;
            this.qrError = '';
            this.qrOpen = true;
            this._qrFetchToken();
        },

        qrCloseModal() {
            this.qrOpen = false;
            this._qrStopAll();
        },

        _qrStopAll() {
            if (this._qrTimerRef) { clearInterval(this._qrTimerRef); this._qrTimerRef = null; }
            if (this._qrPollRef) { clearInterval(this._qrPollRef); this._qrPollRef = null; }
            if (this._qrRotateRef) { clearTimeout(this._qrRotateRef); this._qrRotateRef = null; }
        },

        async _qrFetchToken() {
            this.qrLoading = true;
            this.qrError = '';
            const csrfMeta = document.querySelector('meta[name=csrf-token]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
            try {
                const resp = await fetch(`/user/schedules/${this.qrScheduleId}/checkin-token`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' }
                });
                const data = await resp.json();
                if (!resp.ok) {
                    this.qrError = data.message || 'Gagal memuat token QR.';
                    this.qrLoading = false;
                    return;
                }
                this.qrToken = data.token;
                this.qrExpiresIn = data.expires_in;
                this.qrRotateIn = data.rotate_in;
                this.qrLoading = false;
                this.$nextTick(function() { this._qrRender(); }.bind(this));
                this._qrStartCountdown();
                this._qrScheduleRotate();
                if (!this._qrPollRef) this._qrStartPolling();
            } catch (e) {
                this.qrError = 'Koneksi gagal. Periksa internet Anda.';
                this.qrLoading = false;
            }
        },

        _qrRender() {
            const el = document.getElementById('qr-canvas-container');
            if (!el || !this.qrToken) return;
            if (typeof QRCode === 'undefined') {
                setTimeout(function() { this._qrRender(); }.bind(this), 250);
                return;
            }
            el.innerHTML = '';
            new QRCode(el, {
                text: this.qrToken,
                width: 200,
                height: 200,
                colorDark: '#1d4ed8',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        },

        _qrStartCountdown() {
            if (this._qrTimerRef) clearInterval(this._qrTimerRef);
            this._qrTimerRef = setInterval(() => {
                if (this.qrExpiresIn > 0) this.qrExpiresIn--;
                if (this.qrRotateIn > 0) this.qrRotateIn--;
            }, 1000);
        },

        _qrScheduleRotate() {
            if (this._qrRotateRef) clearTimeout(this._qrRotateRef);
            const delay = (this.qrRotateIn > 0 ? this.qrRotateIn : 45) * 1000;
            this._qrRotateRef = setTimeout(() => {
                if (this.qrOpen && !this.qrCheckedIn) this._qrFetchToken();
            }, delay);
        },

        _qrStartPolling() {
            this._qrPollRef = setInterval(async () => {
                if (!this.qrOpen || this.qrCheckedIn) { clearInterval(this._qrPollRef); this._qrPollRef = null; return; }
                try {
                    const resp = await fetch(`/user/schedules/${this.qrScheduleId}/checkin-status`, { headers: { 'Accept': 'application/json' } });
                    const data = await resp.json();
                    if (data.checked_in) {
                        this.qrCheckedIn = true;
                        this.qrCheckedAt = data.checked_in_at || '';
                        this.qrPointsAwarded = data.points_awarded ? (data.points_amount || 0) : 0;
                        this.qrCurrentStreak = data.current_streak || 0;
                        this._qrStopAll();
                    }
                } catch (e) {}
            }, 3500);
        }
    }" class="space-y-8 w-full max-w-7xl">

        {{-- Flash messages --}}
        @if(session('error'))
            <div role="status" class="flex items-start gap-3 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm font-semibold text-rose-800 shadow-xs">
                <span class="flex-shrink-0 w-5 h-5 rounded-full bg-rose-500 text-white flex items-center justify-center text-xs font-bold">!</span>
                <span>{{ session('error') }}</span>
            </div>
        @endif
        @if(session('success'))
            <div role="status" class="flex items-start gap-3 rounded-2xl bg-emerald-50 border border-emerald-200 p-4 text-sm font-semibold text-emerald-800 shadow-xs">
                <span class="flex-shrink-0 w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                </span>
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if(session('info'))
            <div role="status" class="flex items-start gap-3 rounded-2xl bg-blue-50 border border-blue-200 p-4 text-sm font-semibold text-blue-800 shadow-xs">
                <span class="flex-shrink-0 w-5 h-5 rounded-full bg-blue-500 text-white flex items-center justify-center text-xs font-bold">i</span>
                <span>{{ session('info') }}</span>
            </div>
        @endif
        @if(session('status') || session('streak_error') || session('participation_error'))
            <div role="status" class="rounded-xl {{ session('streak_error') || session('participation_error') ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' }} p-4 text-sm font-semibold">
                {{ session('status') ?? session('streak_error') ?? session('participation_error') }}
            </div>
        @endif

        @if(Auth::user()->isJoinBlocked())
            <div role="alert" class="flex items-start gap-3 rounded-2xl bg-amber-50 border border-amber-200 p-4 sm:p-5 text-sm font-semibold text-amber-900 shadow-xs">
                <span class="flex-shrink-0 text-2xl">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </span>
                <div>
                    <h4 class="font-bold text-sm sm:text-base text-amber-950">Pendaftaran Jadwal Sedang Dibatasi</h4>
                    <p class="mt-0.5 text-xs text-amber-800">
                        Akun Anda terkena sanksi pembatasan pendaftaran jadwal hingga <strong>{{ Auth::user()->join_blocked_until->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y, H:i') }} WIB</strong> karena akumulasi ketidakhadiran (no-show).
                    </p>
                </div>
            </div>
        @endif

        @php
            $hasAnnouncementsOrToday = $announcements->isNotEmpty() || (bool) $todayJoinedSchedule;
        @endphp
        <section aria-labelledby="user-announcements-heading" class="glass-card rounded-2xl border border-cyan-100/90 bg-gradient-to-r from-white via-[#F8FAFF] to-cyan-50/60 {{ $hasAnnouncementsOrToday ? 'p-4 sm:p-5' : 'px-4 py-3.5 sm:px-5 sm:py-4' }}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 border border-blue-100 text-blue-600 mt-0.5" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-widest text-cyan-700">Informasi untukmu</span>
                            @if(!$hasAnnouncementsOrToday)
                                <span class="text-[10px] font-semibold text-slate-400">&middot; Otomatis ~24 jam sebelum kegiatan</span>
                            @endif
                        </div>
                        <h2 id="user-announcements-heading" class="mt-0.5 text-lg sm:text-xl font-extrabold tracking-tight text-slate-900">Pengumuman &amp; Pengingat</h2>
                        @if($hasAnnouncementsOrToday)
                            <p class="mt-0.5 text-xs text-slate-600">Pengingat event dan jadwal dengan pendaftaran aktif akan muncul menjelang waktu pelaksanaan.</p>
                        @endif
                    </div>
                </div>
                @if($announcements->isNotEmpty())
                    <span class="rounded-full bg-white border border-cyan-100 px-3 py-1 text-xs font-bold text-cyan-700 shadow-xs shrink-0">{{ $announcements->whereNull('read_at')->count() }} belum dibaca</span>
                @endif
            </div>

            @if($todayJoinedSchedule)
                @php
                    $tjsItemPayload = [
                        'id' => 'schedule-' . $todayJoinedSchedule->id,
                        'raw_id' => $todayJoinedSchedule->id,
                        'kind' => 'schedule',
                        'type' => 'latihan_rutin',
                        'title' => $todayJoinedSchedule->title,
                        'level' => $todayJoinedSchedule->level,
                        'level_label' => $todayJoinedSchedule->levelLabel(),
                        'level_badge_class' => $todayJoinedSchedule->levelBadgeClass(),
                        'description' => $todayJoinedSchedule->description,
                        'community' => $todayJoinedSchedule->community?->name ?? 'Komunitas',
                        'sport' => $todayJoinedSchedule->community?->sport_category ?? 'olahraga',
                        'location' => $todayJoinedSchedule->location,
                        'maps_url' => $todayJoinedSchedule->maps_url,
                        'date' => $todayJoinedSchedule->date ? $todayJoinedSchedule->date->format('Y-m-d') : null,
                        'date_formatted' => $todayJoinedSchedule->date ? $todayJoinedSchedule->date->locale('id')->isoFormat('dddd, D MMMM Y') : $todayJoinedSchedule->dayLabel(),
                        'start' => substr($todayJoinedSchedule->start_time, 0, 5),
                        'end' => substr($todayJoinedSchedule->end_time, 0, 5),
                        'capacity' => $todayJoinedSchedule->capacity,
                        'filled' => $todayJoinedSchedule->activeParticipantsCount(),
                        'remaining' => $todayJoinedSchedule->remainingSlots(),
                        'status' => $todayJoinedSchedule->status,
                        'is_finished' => $todayJoinedSchedule->isFinished(),
                        'is_cancelled' => $todayJoinedSchedule->isCancelled(),
                        'streak_enabled' => (bool) $todayJoinedSchedule->streak_enabled,
                        'is_today' => true,
                    ];
                @endphp
                <article @click="openScheduleDetail(@js($tjsItemPayload))"
                         class="mt-3.5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200/80 bg-gradient-to-r from-blue-50/90 via-white to-cyan-50/80 p-3.5 sm:p-4 shadow-xs cursor-pointer hover:border-blue-300 hover:shadow-sm transition">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 to-cyan-500 text-white shadow-xs" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-blue-600 text-white px-2 py-0.5 text-[10px] font-bold">Hari Ini</span>
                                <span class="rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-bold">Terdaftar</span>
                                <h3 class="text-sm sm:text-base font-extrabold text-slate-900 truncate">{{ $todayJoinedSchedule->title }}</h3>
                            </div>
                            <div class="mt-1.5 text-xs text-slate-600 flex flex-wrap items-center gap-x-4 gap-y-1">
                                <span class="inline-flex items-center gap-1.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span>{{ substr($todayJoinedSchedule->start_time, 0, 5) }} - {{ substr($todayJoinedSchedule->end_time, 0, 5) }} WIB</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <span>{{ $todayJoinedSchedule->location }}</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <span>{{ $todayJoinedSchedule->community?->name }}</span>
                                </span>
                            </div>
                        </div>
                    </div>
                    <button type="button"
                            @click.stop="openScheduleDetail(@js($tjsItemPayload))"
                            class="rounded-xl bg-blue-600 hover:bg-blue-500 text-white px-4 py-2.5 text-xs font-bold transition shadow-xs inline-flex items-center gap-1.5 shrink-0 cursor-pointer">
                        <span>Lihat Detail Sesi</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                        </svg>
                    </button>
                </article>
            @endif

            @if($announcements->isEmpty() && !$todayJoinedSchedule)
                <div class="mt-2.5 flex items-center gap-2.5 rounded-xl border border-blue-100/80 bg-white/85 px-3.5 py-2.5 text-xs text-slate-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <p class="leading-snug">Belum ada pengingat kegiatan. Setelah pendaftaran event atau jadwal aktif, pengingat akan tampil sekitar 24 jam sebelum kegiatan.</p>
                </div>
            @elseif($announcements->isNotEmpty())
                <div class="mt-3.5 space-y-2.5">
                    @foreach($announcements as $announcement)
                        @php
                            $announcementAgendaKey = match ($announcement->notifiable_type) {
                                \App\Models\Event::class => 'event-' . $announcement->notifiable_id,
                                \App\Models\Schedule::class => 'schedule-' . $announcement->notifiable_id,
                                default => null,
                            };
                            $announcementPayload = $announcementAgendaKey ? $agendaItemsById->get($announcementAgendaKey) : null;
                        @endphp
                        <article @if($announcementPayload) @click="openScheduleDetail(@js($announcementPayload))" @endif
                                 class="flex flex-wrap items-start justify-between gap-3 rounded-xl border {{ $announcement->read_at ? 'border-slate-100 bg-white/75' : 'border-cyan-100 bg-white shadow-2xs' }} p-3.5 sm:p-4 transition-colors {{ $announcementPayload ? 'cursor-pointer hover:border-blue-300 hover:shadow-sm' : '' }}">
                            <div class="flex min-w-0 flex-1 items-start gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $announcement->type === 'event_reminder' ? 'bg-cyan-50 border border-cyan-100 text-cyan-700' : 'bg-blue-50 border border-blue-100 text-blue-700' }}" aria-hidden="true">
                                    @if($announcement->type === 'event_reminder')
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                        </svg>
                                    @else
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                        </svg>
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-bold text-slate-900">{{ $announcement->title }}</h3>
                                        @if(!$announcement->read_at)<span class="rounded-full bg-cyan-100 px-2 py-0.5 text-[10px] font-bold text-cyan-800">Baru</span>@endif
                                    </div>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-600">{{ $announcement->body }}</p>
                                    <time class="mt-1.5 inline-flex items-center gap-1 text-[10px] font-medium text-slate-400" datetime="{{ $announcement->created_at?->toIso8601String() }}">
                                        Dibuat {{ $announcement->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    </time>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0" @click.stop>
                                @if($announcementPayload)
                                    <button type="button"
                                            @click="openScheduleDetail(@js($announcementPayload))"
                                            class="rounded-lg bg-blue-600 hover:bg-blue-500 px-3 py-1.5 text-xs font-bold text-white transition-colors inline-flex items-center gap-1 cursor-pointer">
                                        <span>Lihat Detail Sesi</span>
                                    </button>
                                @endif
                                @if(!$announcement->read_at)
                                    <form method="POST" action="{{ route('user.announcements.read', $announcement) }}">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-blue-100 bg-white px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer">Tandai dibaca</button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- ============================================================
             5. MODUL: KALENDER JADWAL & AGENDA OLAHRAGA
             ============================================================ --}}
        <section x-show="activeSection === 'agenda'" x-cloak class="space-y-6">
            <div class="relative overflow-hidden rounded-2xl border border-blue-200/80 bg-gradient-to-r from-white via-blue-50/70 to-cyan-50/40 p-6 sm:p-8 shadow-xs">
                <div class="relative z-10 grid gap-5 lg:grid-cols-[1fr_auto] lg:items-end">
                    <div>
                        <span class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-blue-600">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>Agenda Olahraga Terjadwal</span>
                        </span>
                        <h3 class="mt-2 text-3xl sm:text-4xl font-extrabold tracking-tight text-slate-900">Jadwal &amp; Agenda Olahraga</h3>
                        <p class="mt-2 max-w-2xl text-sm sm:text-base text-slate-600">Temukan sesi latihan rutin, fun match, dan turnamen dari komunitas yang kamu ikuti.</p>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="sr-only" for="agenda-search-input">Cari agenda</label>
                        <input id="agenda-search-input" type="search" x-model.debounce.200ms="agendaSearchQuery"
                               placeholder="Cari nama agenda, komunitas, atau lokasi..."
                               class="glass-input rounded-xl px-4 py-3 text-sm text-slate-700 sm:col-span-2">
                        <label class="sr-only" for="agenda-community-filter">Filter komunitas</label>
                        <select id="agenda-community-filter" x-model="agendaCommunityFilter" class="glass-input rounded-xl px-4 py-3 text-sm text-slate-700">
                            <option value="all">Semua Komunitas</option>
                            <template x-for="community in agendaCommunities" :key="community"><option :value="community" x-text="community"></option></template>
                        </select>
                        <label class="sr-only" for="agenda-type-filter">Filter jenis kegiatan</label>
                        <select id="agenda-type-filter" x-model="agendaTypeFilter" class="glass-input rounded-xl px-4 py-3 text-sm text-slate-700">
                            <option value="all">Semua Jenis Kegiatan</option>
                            <option value="latihan_rutin">Latihan Rutin</option>
                            <option value="fun_match">Fun Match</option>
                            <option value="tournament">Turnamen</option>
                            <option value="gathering">Gathering</option>
                            <option value="workshop">Workshop</option>
                            <option value="other">Lainnya</option>
                        </select>

                        {{-- Filter: Semua / Paling Ramai / Diikuti Saya --}}
                        <div class="flex rounded-xl border border-blue-100 bg-white/90 p-1 sm:col-span-2 shadow-2xs gap-1">
                            <button type="button" @click="agendaScheduleFilter = 'all'"
                                :class="agendaScheduleFilter === 'all' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800'"
                                class="flex-1 rounded-lg px-3 py-2 text-xs font-semibold transition-all inline-flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Semua</span>
                            </button>
                            <button type="button" @click="agendaScheduleFilter = 'popular'"
                                :class="agendaScheduleFilter === 'popular' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800'"
                                class="flex-1 rounded-lg px-3 py-2 text-xs font-semibold transition-all inline-flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                                </svg>
                                <span>Terpopuler</span>
                            </button>
                            <button type="button" @click="agendaScheduleFilter = 'mine'"
                                :class="agendaScheduleFilter === 'mine' ? 'bg-cyan-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800'"
                                class="flex-1 rounded-lg px-3 py-2 text-xs font-semibold transition-all inline-flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                                <span>Diikuti Saya</span>
                            </button>
                        </div>

                        <div class="flex rounded-xl border border-blue-100 bg-white/90 p-1 sm:col-span-2 shadow-2xs gap-1">
                            <button type="button" @click="agendaView = 'calendar'" :class="agendaView === 'calendar' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800'" class="flex-1 rounded-lg px-3 py-2 text-sm font-semibold transition-all inline-flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Kalender Bulan</span>
                            </button>
                            <button type="button" @click="agendaView = 'list'" :class="agendaView === 'list' ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-800'" class="flex-1 rounded-lg px-3 py-2 text-sm font-semibold transition-all inline-flex items-center justify-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                                </svg>
                                <span>Daftar List</span>
                            </button>
                        </div>

                        {{-- Info badge ketika filter aktif --}}
                        <div x-show="agendaScheduleFilter !== 'all'" class="sm:col-span-2 flex items-center gap-2 rounded-xl bg-blue-50 border border-blue-100 px-3 py-2 text-xs text-blue-700 font-semibold">
                            <span x-show="agendaScheduleFilter === 'mine'" class="inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                                <span>Menampilkan jadwal yang sudah kamu ikuti</span>
                            </span>
                            <span x-show="agendaScheduleFilter === 'popular'" class="inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                                </svg>
                                <span>Menampilkan jadwal dengan kepadatan peserta &ge;50%</span>
                            </span>
                            <button type="button" @click="agendaScheduleFilter = 'all'" class="ml-auto text-[11px] underline text-blue-500">Reset</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 xl:grid-cols-[minmax(0,1.9fr)_minmax(320px,0.95fr)]">
                <div x-show="agendaView === 'calendar'" class="glass-card rounded-2xl p-4 sm:p-6">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <h4 class="text-xl sm:text-2xl font-extrabold text-slate-900" x-text="agendaMonth.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })"></h4>
                            <div class="flex items-center gap-1 rounded-xl bg-blue-50/80 p-1 border border-blue-100">
                                <button type="button" @click="agendaShiftMonth(-1)" class="rounded-lg px-2.5 py-1.5 text-blue-700 hover:bg-white transition-colors" aria-label="Bulan sebelumnya">‹</button>
                                <button type="button" @click="agendaMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1); agendaSelectDate(new Date())" class="rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-blue-700 shadow-2xs">Hari Ini</button>
                                <button type="button" @click="agendaShiftMonth(1)" class="rounded-lg px-2.5 py-1.5 text-blue-700 hover:bg-white transition-colors" aria-label="Bulan berikutnya">›</button>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2 text-[11px] font-semibold text-slate-600">
                            <span class="rounded-full bg-blue-50 border border-blue-100 px-2.5 py-1 text-blue-700 inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 shrink-0" viewBox="0 0 8 8" fill="currentColor" aria-hidden="true">
                                    <circle cx="4" cy="4" r="4"/>
                                </svg>
                                <span>Latihan Rutin</span>
                            </span>
                            <span class="rounded-full bg-cyan-50 border border-cyan-100 px-2.5 py-1 text-cyan-700 inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 shrink-0" viewBox="0 0 8 8" fill="currentColor" aria-hidden="true">
                                    <circle cx="4" cy="4" r="4"/>
                                </svg>
                                <span>Fun Match</span>
                            </span>
                            <span class="rounded-full bg-amber-50 border border-amber-100 px-2.5 py-1 text-amber-700 inline-flex items-center gap-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 shrink-0" viewBox="0 0 8 8" fill="currentColor" aria-hidden="true">
                                    <circle cx="4" cy="4" r="4"/>
                                </svg>
                                <span>Turnamen</span>
                            </span>
                        </div>
                    </div>
                    {{-- Kalender Mobile (390px): mini grid angka + dot, daftar item tanggal terpilih di bawah --}}
                    <div class="sm:hidden space-y-4">
                        <div class="grid grid-cols-7 gap-1">
                            <template x-for="day in ['S', 'S', 'R', 'K', 'J', 'S', 'M']" :key="day + Math.random()">
                                <div class="py-1.5 text-center text-[10px] font-bold uppercase text-slate-400" x-text="day"></div>
                            </template>
                            <template x-for="date in agendaCalendarCells()" :key="'m-' + agendaDateKey(date)">
                                <button type="button"
                                        @click="agendaSelectDate(date)"
                                        :class="[
                                            date.getMonth() === agendaMonth.getMonth() ? 'text-slate-800' : 'text-slate-300',
                                            agendaSelectedDate === agendaDateKey(date) ? 'bg-blue-600 text-white font-extrabold shadow-xs' : 'bg-blue-50/40 hover:bg-blue-100/60',
                                            agendaDateKey(date) === agendaDateKey(new Date()) && agendaSelectedDate !== agendaDateKey(date) ? 'ring-1 ring-blue-400 font-bold' : ''
                                        ].join(' ')"
                                        class="h-10 rounded-lg flex flex-col items-center justify-center gap-0.5 text-xs transition-colors">
                                    <span x-text="date.getDate()"></span>
                                    <span class="flex items-center gap-0.5 h-1.5">
                                        <template x-for="dot in agendaForDate(date).slice(0, 3)" :key="'dot-' + dot.id">
                                            <span :class="agendaSelectedDate === agendaDateKey(date) ? 'bg-white' : (dot.kind === 'event' ? 'bg-cyan-500' : 'bg-blue-600')"
                                                  class="w-1 h-1 rounded-full"></span>
                                        </template>
                                    </span>
                                </button>
                            </template>
                        </div>

                        <div class="pt-3 border-t border-slate-100 space-y-2">
                            <div class="text-xs font-bold text-slate-700"
                                 x-text="new Date(`${agendaSelectedDate}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })"></div>
                            <div x-show="agendaForDate(new Date(`${agendaSelectedDate}T00:00:00`)).length === 0"
                                 class="rounded-xl bg-slate-50 border border-slate-100 p-3 text-xs text-slate-400 text-center">
                                Tidak ada agenda pada tanggal ini.
                            </div>
                            <template x-for="item in agendaForDate(new Date(`${agendaSelectedDate}T00:00:00`))" :key="'m-list-' + item.id">
                                <div :class="item.kind === 'event' ? 'border-l-4 border-l-cyan-500' : 'border-l-4 border-l-blue-600'"
                                     class="rounded-xl border border-slate-200/80 bg-white p-3 space-y-2">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <span :class="item.kind === 'event' ? 'bg-cyan-100 text-cyan-800' : 'bg-blue-100 text-blue-700'"
                                              class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                              x-text="item.kind === 'event' ? 'Event' : 'Jadwal Rutin'"></span>
                                        <span class="text-[11px] font-semibold text-slate-500" x-text="`${item.start} ${item.timezone_label || 'WIB'}`"></span>
                                    </div>
                                    <div class="font-bold text-sm text-slate-900 break-words" x-text="item.title"></div>
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <span class="text-xs text-slate-500 truncate" x-text="item.community"></span>
                                        <button type="button" @click="agendaSelectedId = item.id; openScheduleDetail(item)"
                                                class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-bold">
                                            Lihat Detail
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Kalender Desktop --}}
                    <div class="hidden sm:grid grid-cols-7 gap-2">
                        <template x-for="day in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="day"><div class="py-2 text-center text-[10px] font-bold uppercase tracking-wide text-slate-400" x-text="day"></div></template>
                        <template x-for="date in agendaCalendarCells()" :key="agendaDateKey(date)">
                            <button type="button" @click="agendaSelectDate(date)" :class="[
                                date.getMonth() === agendaMonth.getMonth() ? 'bg-blue-50/40 text-slate-700' : 'bg-slate-50/50 text-slate-300',
                                agendaSelectedDate === agendaDateKey(date) ? 'ring-2 ring-blue-500 bg-white shadow-xs' : 'hover:bg-blue-100/50',
                                agendaDateKey(date) === agendaDateKey(new Date()) ? 'font-extrabold border border-blue-300' : 'border border-slate-100'
                            ].join(' ')" class="min-h-24 rounded-xl p-2 text-left transition-colors">
                                <span class="text-xs" x-text="date.getDate()"></span>
                                <div class="mt-1 space-y-1">
                                    <template x-for="item in agendaForDate(date).slice(0, 2)" :key="item.id">
                                        <button type="button"
                                                @click.stop="agendaSelectDate(date); agendaSelectedId = item.id; openScheduleDetail(item)"
                                                :class="item.type === 'latihan_rutin' ? 'bg-blue-100/90 text-blue-800 hover:bg-blue-200' : (item.type === 'fun_match' ? 'bg-cyan-100/90 text-cyan-800 hover:bg-cyan-200' : 'bg-amber-100/90 text-amber-800 hover:bg-amber-200')"
                                                class="block w-full text-left truncate rounded-md px-1 py-0.5 text-[9px] font-semibold cursor-pointer transition"
                                                x-text="`${item.start} ${item.title}`">
                                        </button>
                                    </template>
                                    <span x-show="agendaForDate(date).length > 2" class="block text-[9px] text-slate-500" x-text="`+${agendaForDate(date).length - 2} agenda`"></span>
                                </div>
                            </button>
                        </template>
                    </div>
                </div>

                <div x-show="agendaView === 'list'" class="glass-card rounded-2xl p-4 sm:p-6">
                    <h4 class="text-xl font-extrabold text-slate-900">Agenda Mendatang</h4>
                    <p class="mb-4 mt-1 text-xs text-slate-500">Jadwal dalam 60 hari ke depan, dikelompokkan per tanggal</p>
                    <div x-show="agendaGroupedUpcoming.length === 0" class="rounded-xl bg-blue-50/50 border border-blue-100 p-6 text-center text-sm text-slate-500">Belum ada agenda olahraga yang sesuai filter.</div>
                    <div class="max-h-[680px] space-y-5 overflow-y-auto pr-1">
                        <template x-for="group in agendaGroupedUpcoming" :key="group.date">
                            <div class="space-y-2.5">
                                {{-- Pemisah & Label Tanggal --}}
                                <div class="sticky top-0 z-10 flex items-center gap-2 bg-white/95 backdrop-blur-xs py-1.5 border-b border-blue-100">
                                    <span class="w-2 h-2 rounded-full bg-blue-600 shrink-0"></span>
                                    <span class="text-xs font-extrabold uppercase tracking-wide text-blue-700" x-text="group.dateLabel"></span>
                                    <span class="ml-auto text-[11px] font-semibold text-slate-400" x-text="`${group.items.length} kegiatan`"></span>
                                </div>

                                <template x-for="item in group.items" :key="`${item.id}-${item.occurrenceDate}`">
                                    <div :class="item.kind === 'event' ? 'border-l-4 border-l-cyan-500 bg-cyan-50/20' : 'border-l-4 border-l-blue-600 bg-blue-50/20'"
                                         class="w-full rounded-xl border border-slate-200/80 p-3.5 sm:p-4 transition hover:border-blue-300 hover:shadow-xs space-y-2.5">
                                        <div class="flex items-start justify-between gap-2 flex-wrap">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span :class="item.kind === 'event' ? 'bg-cyan-100 text-cyan-800 border-cyan-200' : 'bg-blue-100 text-blue-700 border-blue-200'"
                                                      class="rounded-full border px-2.5 py-0.5 text-[10px] font-bold"
                                                      x-text="item.kind === 'event' ? 'Event' : 'Jadwal Rutin'"></span>
                                                <span x-show="item.is_paid"
                                                      class="rounded-full bg-amber-50 text-amber-800 border border-amber-200 px-2.5 py-0.5 text-[10px] font-bold"
                                                      x-text="`Berbayar · ${item.fee_formatted}`"></span>
                                                <span x-show="item.is_joined"
                                                      class="rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold"
                                                      x-text="item.participant_status_label || 'Sudah Ikut'"></span>
                                                <span x-show="!item.is_joined && item.is_full"
                                                      class="rounded-full bg-slate-100 text-slate-600 border border-slate-200 px-2 py-0.5 text-[10px] font-bold">
                                                    Penuh
                                                </span>
                                            </div>
                                            <span class="text-xs font-semibold text-slate-500"
                                                  x-text="`${item.start}${item.end ? '–' + item.end : ''} ${item.timezone_label || 'WIB'}`"></span>
                                        </div>

                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 text-sm sm:text-base break-words" x-text="item.title"></div>
                                            <div class="mt-0.5 text-xs text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <span class="font-medium text-slate-700" x-text="item.community"></span>
                                                <span>&bull;</span>
                                                <span x-text="item.location || 'Lokasi belum ditentukan'"></span>
                                            </div>
                                        </div>

                                        <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                                            <span class="text-[11px] text-slate-500"
                                                  x-text="item.capacity !== null ? `Sisa ${item.remaining} dari ${item.capacity} slot` : 'Kuota bebas'"></span>
                                            <button type="button"
                                                    @click="agendaSelectedDate = item.occurrenceDate; agendaSelectedId = item.id; agendaMonth = new Date(`${item.occurrenceDate}T00:00:00`); openScheduleDetail(item)"
                                                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition cursor-pointer">
                                                Lihat Detail
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <aside class="space-y-5">
                    <div class="glass-card rounded-2xl p-5 sm:p-6">
                        <template x-if="agendaSelectedItem">
                            <div>
                                <div class="mb-4 flex items-start justify-between gap-3">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span :class="agendaSelectedItem.type === 'latihan_rutin' ? 'bg-blue-100 text-blue-700' : 'bg-cyan-100 text-cyan-700'" class="rounded-full px-3 py-1 text-[10px] font-bold" x-text="agendaSelectedItem.type === 'latihan_rutin' ? 'Latihan Rutin' : agendaSelectedItem.type.split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ')"></span>
                                        <span x-show="agendaSelectedItem.level_label" :class="agendaSelectedItem.level_badge_class || 'bg-slate-100 text-slate-700 border-slate-200'" class="rounded-full px-2.5 py-0.5 text-[10px] font-bold border" x-text="agendaSelectedItem.level_label"></span>
                                        <span x-show="agendaSelectedItem.is_recurring" class="rounded-full bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold text-indigo-700 inline-flex items-center gap-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                            </svg>
                                            <span>Seri</span>
                                        </span>
                                        <span x-show="agendaSelectedItem.streak_enabled" class="rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[10px] font-bold text-amber-700 inline-flex items-center gap-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                                            </svg>
                                            <span>Streak Aktif</span>
                                        </span>
                                    </div>
                                    <span class="rounded-full bg-slate-100 px-3 py-1 text-[10px] font-bold text-slate-600" x-text="agendaSelectedItem.sport"></span>
                                </div>
                                <h4 class="text-2xl font-extrabold leading-tight text-slate-900" x-text="agendaSelectedItem.title"></h4>
                                <p class="mt-2 text-sm text-slate-500" x-text="agendaSelectedItem.description || `Kegiatan olahraga bersama ${agendaSelectedItem.community}.`"></p>
                                <div class="mt-5 space-y-4 rounded-xl bg-blue-50/70 border border-blue-100 p-4">
                                    <div><span class="block text-[10px] font-bold uppercase text-slate-400">Waktu &amp; Tanggal</span><strong class="mt-1 block text-sm text-slate-800" x-text="agendaSelectedItem.date ? new Date(`${agendaSelectedItem.date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : `${agendaSelectedItem.start} WIB`"></strong><span class="text-xs text-slate-500" x-text="`${agendaSelectedItem.start}${agendaSelectedItem.end ? ` – ${agendaSelectedItem.end}` : ''} WIB`"></span></div>
                                    <div><span class="block text-[10px] font-bold uppercase text-slate-400">Titik Kumpul</span><strong class="mt-1 block text-sm text-slate-800" x-text="agendaSelectedItem.location || 'Lokasi belum ditentukan'"></strong><span class="text-xs text-slate-500" x-text="agendaSelectedItem.community"></span></div>
                                    <div><span class="block text-[10px] font-bold uppercase text-slate-400">Kapasitas Slot</span><strong class="mt-1 block text-sm text-slate-800" x-text="agendaSelectedItem.capacity ? `${agendaSelectedItem.filled || 0}/${agendaSelectedItem.capacity} Peserta` : `${agendaSelectedItem.filled || 0} Peserta (Tanpa batas slot)`"></strong></div>
                                </div>
                                <a x-show="agendaSelectedItem.maps_url" :href="agendaSelectedItem.maps_url" target="_blank" rel="noopener noreferrer" class="mt-5 block w-full rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 hover:from-blue-700 hover:to-cyan-600 px-4 py-3 text-center text-sm font-bold text-white shadow-md shadow-blue-500/20 transition-all">Buka Peta Lokasi <span aria-hidden="true">→</span></a>

                                {{-- Status join / tombol join berdasarkan item yang dipilih --}}
                                <div class="mt-3 space-y-2" x-show="agendaSelectedItem">
                                    <div x-show="isJoinedItem(agendaSelectedItem)"
                                         class="flex items-center justify-between gap-2 p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                                        <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-800">
                                            <span class="w-4 h-4 rounded-full bg-emerald-500 text-white flex items-center justify-center">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                </svg>
                                            </span>
                                            <span x-text="agendaSelectedItem.is_finished ? 'Terdaftar (Selesai)' : 'Terdaftar'"></span>
                                        </div>
                                        <template x-if="agendaSelectedItem && agendaSelectedItem.kind === 'schedule' && !agendaSelectedItem.is_finished">
                                            <form method="POST" action="{{ route('user.participation.cancel') }}" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan keikutsertaan dalam jadwal ini?')">
                                                @csrf
                                                <input type="hidden" name="type" value="schedule">
                                                <input type="hidden" name="id" :value="agendaSelectedItem.raw_id || agendaSelectedItem.id.replace('schedule-','')">
                                                <button type="submit" class="px-2.5 py-1 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 text-rose-700 text-xs font-bold transition">
                                                    Batalkan
                                                </button>
                                            </form>
                                        </template>
                                    </div>
                                    <div x-show="!isJoinedItem(agendaSelectedItem)" class="space-y-2">
                                        <template x-if="agendaSelectedItem && agendaSelectedItem.kind === 'schedule'">
                                            <form method="POST" :action="`/user/schedules/${agendaSelectedItem.raw_id || agendaSelectedItem.id.replace('schedule-','')}/join`">
                                                @csrf
                                                <button type="submit"
                                                        :disabled="agendaSelectedItem.is_full || agendaSelectedItem.is_finished"
                                                        :class="(agendaSelectedItem.is_full || agendaSelectedItem.is_finished) ? 'bg-slate-200 text-slate-500 cursor-not-allowed' : 'bg-gradient-to-r from-blue-600 to-blue-500 hover:brightness-105 text-white'"
                                                        class="w-full rounded-xl px-4 py-3 text-center text-sm font-bold shadow-xs transition-all"
                                                        x-text="agendaSelectedItem.is_finished ? 'Sesi Telah Selesai' : (agendaSelectedItem.is_full ? 'Penuh' : 'Ikuti')">
                                                </button>
                                            </form>
                                        </template>
                                        <template x-if="agendaSelectedItem && agendaSelectedItem.kind === 'event'">
                                            <form method="POST" :action="`/user/events/${agendaSelectedItem.id.replace('event-','')}/join`">
                                                @csrf
                                                <button type="submit"
                                                        :disabled="agendaSelectedItem.is_full || agendaSelectedItem.is_finished || agendaSelectedItem.is_registration_closed"
                                                        :class="(agendaSelectedItem.is_full || agendaSelectedItem.is_finished || agendaSelectedItem.is_registration_closed) ? 'bg-slate-200 text-slate-500 cursor-not-allowed' : 'bg-gradient-to-r from-blue-600 to-cyan-500 hover:brightness-105 text-white'"
                                                        class="w-full rounded-xl px-4 py-3 text-center text-sm font-bold shadow-xs transition-all"
                                                        x-text="agendaSelectedItem.is_finished ? 'Event Telah Selesai' : (agendaSelectedItem.is_registration_closed ? 'Pendaftaran Ditutup' : (agendaSelectedItem.is_full ? 'Penuh' : (agendaSelectedItem.is_paid ? `Ikuti · ${agendaSelectedItem.fee_formatted}` : 'Ikuti')))">
                                                </button>
                                            </form>
                                        </template>
                                    </div>

                                    <button type="button" @click="openScheduleDetail(agendaSelectedItem)" class="w-full py-2 px-3 rounded-xl border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-blue-700 text-xs font-bold transition flex items-center justify-center gap-1.5">
                                        <span>Buka Modal Detail</span>
                                        <span>&rarr;</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                        <div x-show="!agendaSelectedItem" class="py-8 text-center">
                            <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 border border-blue-100">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <h4 class="font-bold text-slate-800">Pilih tanggal agenda</h4>
                            <p class="mt-1 text-xs text-slate-500">Pilih tanggal pada kalender untuk melihat detail kegiatan.</p>
                        </div>
                    </div>
                    <div class="glass-card rounded-2xl p-5">
                        <h4 class="font-bold text-slate-900">Agenda olahraga</h4>
                        <div class="mt-3 flex flex-wrap gap-2 text-xs"><span class="rounded-full bg-blue-50 border border-blue-100 px-3 py-1.5 text-blue-700 font-semibold">{{ $schedules->count() }} latihan rutin</span><span class="rounded-full bg-cyan-50 border border-cyan-100 px-3 py-1.5 text-cyan-700 font-semibold">{{ $events->count() }} event</span></div>
                    </div>
                </aside>
            </div>
        </section>

        {{-- ============================================================
             6. LEADERBOARD PER CABANG OLAHRAGA (RF-09)
             ============================================================ --}}
        <section x-show="activeSection === 'leaderboard'" x-cloak class="space-y-6">
            {{-- Section banner --}}
            <div class="relative overflow-hidden rounded-2xl border border-blue-100 bg-gradient-to-r from-white via-blue-50/45 to-cyan-50/35 p-5 sm:p-8 shadow-xs">
                <div class="absolute -right-12 -top-12 w-64 h-64 rounded-full bg-gradient-to-br from-blue-200/20 to-transparent blur-3xl pointer-events-none" aria-hidden="true"></div>
                <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold uppercase tracking-wide text-blue-700">
                            <span class="active-dot"></span>Papan Peringkat Bugar.in
                        </span>
                        <h3 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight text-slate-900">Leaderboard Cabang Olahraga</h3>
                        <p class="mt-2 max-w-2xl text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Peringkat dihitung berdasarkan jumlah kehadiran terverifikasi pada masing-masing cabang olahraga, bukan dari Poin Gerak, login harian, maupun streak.
                        </p>
                    </div>
                    <div class="shrink-0 rounded-xl border border-blue-100 bg-white/95 px-4 py-3 text-xs shadow-2xs">
                        <div class="flex items-center gap-2 font-bold text-blue-700">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>Periode: {{ $leaderboard['period']['label'] }}</span>
                        </div>
                        @if(!empty($leaderboard['period']['start_date']))
                            <p class="mt-1 text-[11px] font-medium text-slate-500">
                                Sejak {{ \Carbon\Carbon::parse($leaderboard['period']['start_date'])->locale('id')->translatedFormat('d M Y') }}
                            </p>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Empty state bila belum ada kehadiran pada periode ini --}}
            <div x-show="leaderboardCategories.length === 0" class="glass-card rounded-2xl border border-blue-100 p-8 sm:p-10 text-center">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 border border-blue-100 text-blue-600" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0"/>
                    </svg>
                </div>
                <h4 class="mt-4 text-lg font-extrabold text-slate-900">Belum ada kehadiran pada periode ini</h4>
                <p class="mt-1.5 mx-auto max-w-md text-xs sm:text-sm text-slate-500 leading-relaxed">
                    Daftar peringkat akan tampil otomatis setelah ada pengguna yang tercatat hadir di jadwal atau event komunitas pada periode {{ strtolower($leaderboard['period']['label']) }}.
                </p>
            </div>

            {{-- Konten leaderboard saat data tersedia --}}
            <template x-if="leaderboardCategories.length > 0">
                <div class="space-y-6">
                    {{-- Pemilih cabang olahraga (Tabs responsif) --}}
                    <div class="glass-card rounded-2xl border border-blue-100 p-4 sm:p-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Pilih Cabang Olahraga</span>
                                <p class="mt-0.5 text-xs text-slate-500">Menampilkan hingga {{ $leaderboard['max_categories'] }} cabang olahraga teraktif berdasarkan total kehadiran.</p>
                            </div>
                            <span class="text-xs font-semibold text-slate-500 tabular-nums" x-show="leaderboardActiveSport" x-text="`${Number(leaderboardActiveSport?.total_attendances ?? 0).toLocaleString('id-ID')} total kehadiran`"></span>
                        </div>

                        <div class="mt-3.5 flex flex-wrap gap-2" role="tablist" aria-label="Cabang olahraga leaderboard">
                            <template x-for="cat in leaderboardCategories" :key="cat.key">
                                <button type="button"
                                        role="tab"
                                        :aria-selected="leaderboardActiveSport?.key === cat.key"
                                        @click="leaderboardCategory = cat.key"
                                        :class="leaderboardActiveSport?.key === cat.key
                                            ? 'bg-blue-600 text-white border-blue-600 shadow-sm shadow-blue-200/70'
                                            : 'bg-white text-slate-700 border-blue-100 hover:bg-blue-50'"
                                        class="inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-xs font-bold transition-colors min-h-[40px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                                    <span x-text="cat.label"></span>
                                    <span :class="leaderboardActiveSport?.key === cat.key ? 'bg-white/20 text-white' : 'bg-blue-50 text-blue-700'"
                                          class="rounded-full px-2 py-0.5 text-[10px] font-extrabold tabular-nums"
                                          x-text="cat.total_attendances"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- Podium Top 3 (Gold, Silver, Bronze sesuai design.md) --}}
                    <div x-show="leaderboardTopThree.length > 0" class="space-y-4">
                        <div class="flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Podium Kehormatan</span>
                                <h4 class="mt-0.5 text-xl sm:text-2xl font-extrabold text-slate-900" x-text="`Top 3 · ${leaderboardActiveSport?.label ?? ''}`"></h4>
                            </div>
                            <span class="text-xs text-slate-500">{{ $leaderboard['period']['label'] }}</span>
                        </div>

                        <div class="grid items-end gap-4 lg:grid-cols-3">
                            <template x-for="person in leaderboardTopThree" :key="`${leaderboardActiveSport?.key}-${person.user_id}`">
                                <article
                                    :class="person.position === 1
                                        ? 'lg:order-2 lg:-translate-y-2 border-[#F59E0B] bg-gradient-to-b from-amber-50/75 via-white to-white shadow-md shadow-amber-100/70'
                                        : person.position === 2
                                            ? 'lg:order-1 border-[#94A3B8] bg-white shadow-xs'
                                            : 'lg:order-3 border-[#D97706] bg-gradient-to-b from-orange-50/55 via-white to-white shadow-xs'"
                                    class="glass-card rounded-2xl border-2 p-5 text-center transition-transform duration-200 hover:-translate-y-1">
                                    <div class="flex items-center justify-center gap-2">
                                        <span
                                            :class="person.position === 1
                                                ? 'bg-[#F59E0B] text-white'
                                                : person.position === 2
                                                    ? 'bg-[#94A3B8] text-white'
                                                    : 'bg-[#D97706] text-white'"
                                            class="inline-flex items-center rounded-full px-3 py-1 text-[11px] font-extrabold tracking-wide"
                                            x-text="`PERINGKAT #${person.position}`">
                                        </span>
                                        <span x-show="person.is_current_user" class="inline-flex rounded-full bg-blue-600 px-2.5 py-1 text-[10px] font-bold text-white">Kamu</span>
                                    </div>

                                    <div class="mx-auto mt-4 flex h-16 w-16 items-center justify-center overflow-hidden rounded-full border-4 border-blue-200 bg-gradient-to-br from-blue-600 to-cyan-500 text-xl font-extrabold text-white shadow-xs">
                                        <template x-if="person.avatar_url && !leaderboardFailedAvatars[person.avatar_url]">
                                            <img :src="person.avatar_url" :alt="person.name" x-on:error="leaderboardFailedAvatars[person.avatar_url] = true" class="h-full w-full object-cover">
                                        </template>
                                        <template x-if="!person.avatar_url || leaderboardFailedAvatars[person.avatar_url]">
                                            <span x-text="leaderboardInitials(person.name)"></span>
                                        </template>
                                    </div>

                                    <h5 class="mt-3 text-base font-extrabold text-slate-900 truncate" x-text="person.name"></h5>
                                    <div class="mt-3 inline-flex items-center gap-1.5 rounded-xl border border-blue-100 bg-blue-50/70 px-3.5 py-2">
                                        <span class="text-base font-extrabold text-blue-700 tabular-nums" x-text="Number(person.count).toLocaleString('id-ID')"></span>
                                        <span class="text-xs font-semibold text-slate-600">kehadiran</span>
                                    </div>
                                </article>
                            </template>
                        </div>
                    </div>

                    {{-- Papan Peringkat Top N + Baris Posisi Pengguna Sendiri --}}
                    <div class="glass-card rounded-2xl border border-blue-100 p-4 sm:p-6">
                        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-blue-100 pb-4">
                            <div>
                                <h4 class="text-lg sm:text-xl font-extrabold text-slate-900" x-text="`Top ${leaderboardData.top_limit} · ${leaderboardActiveSport?.label ?? ''}`"></h4>
                                <p class="mt-0.5 text-xs text-slate-500">Diurutkan dari kehadiran terverifikasi terbanyak pada periode {{ strtolower($leaderboard['period']['label']) }}</p>
                            </div>
                        </div>

                        {{-- Status bila user belum masuk daftar atau berada di luar 10 besar --}}
                        <template x-if="leaderboardViewer && !leaderboardViewer.in_top">
                            <div class="my-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-gradient-to-r from-blue-600 to-cyan-500 p-4 text-white shadow-sm">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="rounded-xl bg-white/20 px-3 py-2 text-lg sm:text-xl font-extrabold tabular-nums shrink-0" x-text="`#${leaderboardViewer.position}`"></span>
                                    <div class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full border-2 border-white/50 bg-white/15 text-xs font-extrabold text-white shrink-0">
                                        <template x-if="leaderboardViewer.avatar_url && !leaderboardFailedAvatars[leaderboardViewer.avatar_url]">
                                            <img :src="leaderboardViewer.avatar_url" :alt="leaderboardViewer.name" x-on:error="leaderboardFailedAvatars[leaderboardViewer.avatar_url] = true" class="h-full w-full object-cover">
                                        </template>
                                        <template x-if="!leaderboardViewer.avatar_url || leaderboardFailedAvatars[leaderboardViewer.avatar_url]">
                                            <span x-text="leaderboardInitials(leaderboardViewer.name)"></span>
                                        </template>
                                    </div>
                                    <div class="min-w-0">
                                        <strong class="block text-sm font-bold truncate" x-text="leaderboardViewer.name"></strong>
                                        <span class="text-xs text-white/85">Posisimu di luar {{ $leaderboard['top_limit'] }} besar</span>
                                    </div>
                                </div>
                                <span class="rounded-xl bg-white/20 px-3 py-1.5 text-xs sm:text-sm font-extrabold tabular-nums shrink-0" x-text="`${Number(leaderboardViewer.count).toLocaleString('id-ID')} kehadiran`"></span>
                            </div>
                        </template>

                        <template x-if="!leaderboardViewer && leaderboardActiveSport">
                            <div class="my-4 flex items-center gap-2.5 rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-3 text-xs text-slate-600">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"/>
                                </svg>
                                <span>Kamu belum memiliki kehadiran terverifikasi di cabang <strong class="text-slate-800" x-text="leaderboardActiveSport.label"></strong> pada periode ini.</span>
                            </div>
                        </template>

                        {{-- Tabel responsif dalam overflow-x-auto tanpa min-width berlebih --}}
                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead>
                                    <tr class="bg-blue-50/90 text-[10px] font-bold uppercase tracking-wider text-blue-700">
                                        <th class="rounded-l-xl px-3 py-3 w-16">Rank</th>
                                        <th class="px-3 py-3">Peserta</th>
                                        <th class="rounded-r-xl px-3 py-3 text-right">Kehadiran</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <template x-for="person in leaderboardEntries" :key="`${leaderboardActiveSport?.key}-row-${person.user_id}`">
                                        <tr :class="person.is_current_user ? 'bg-blue-50/70' : 'hover:bg-slate-50/80'" class="transition-colors">
                                            <td class="px-3 py-3.5 whitespace-nowrap">
                                                <span
                                                    :class="person.position === 1
                                                        ? 'bg-amber-100 text-[#B45309] border-[#F59E0B]/40'
                                                        : person.position === 2
                                                            ? 'bg-slate-100 text-slate-700 border-[#94A3B8]/50'
                                                            : person.position === 3
                                                                ? 'bg-orange-100 text-[#9A3412] border-[#D97706]/40'
                                                                : 'bg-blue-50 text-blue-700 border-blue-100'"
                                                    class="inline-flex h-7 min-w-[2.25rem] items-center justify-center rounded-lg border px-2 text-xs font-extrabold tabular-nums"
                                                    x-text="String(person.position).padStart(2, '0')">
                                                </span>
                                            </td>
                                            <td class="px-3 py-3.5">
                                                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-blue-600 to-cyan-500 text-xs font-extrabold text-white">
                                                        <template x-if="person.avatar_url && !leaderboardFailedAvatars[person.avatar_url]">
                                                            <img :src="person.avatar_url" :alt="person.name" x-on:error="leaderboardFailedAvatars[person.avatar_url] = true" class="h-full w-full object-cover">
                                                        </template>
                                                        <template x-if="!person.avatar_url || leaderboardFailedAvatars[person.avatar_url]">
                                                            <span x-text="leaderboardInitials(person.name)"></span>
                                                        </template>
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                                        <strong class="text-xs sm:text-sm font-bold text-slate-800 truncate max-w-[140px] sm:max-w-xs" x-text="person.name"></strong>
                                                        <span x-show="person.is_current_user" class="rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-bold text-white shrink-0">Kamu</span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-3 py-3.5 text-right whitespace-nowrap">
                                                <span class="inline-flex items-center gap-1 rounded-full bg-cyan-50 border border-cyan-100 px-2.5 py-1 text-xs font-extrabold text-cyan-800 tabular-nums">
                                                    <span x-text="Number(person.count).toLocaleString('id-ID')"></span>
                                                    <span class="hidden sm:inline font-semibold text-cyan-700">kehadiran</span>
                                                </span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </template>
        </section>



        {{-- ============================================================
             3. DASHBOARD UTAMA — SPORTS LIFESTYLE EXPERIENCE
             ============================================================ --}}
        <section x-show="activeSection === 'komunitas'" x-cloak class="space-y-8"
                 x-data="{
                     inspirationIndex: 0,
                     inspirationCount: 6,
                     scrollInspiration(dir) {
                         const track = this.$refs.inspirationTrack;
                         if (!track) return;
                         const card = track.querySelector('[data-inspiration-card]');
                         const step = card ? (card.offsetWidth + 16) : 300;
                         track.scrollBy({ left: dir * step, behavior: 'smooth' });
                     },
                     goToInspiration(idx) {
                         const track = this.$refs.inspirationTrack;
                         if (!track) return;
                         const cards = track.querySelectorAll('[data-inspiration-card]');
                         if (cards[idx]) {
                             cards[idx].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'start' });
                             this.inspirationIndex = idx;
                         }
                     },
                     syncInspirationIndex() {
                         const track = this.$refs.inspirationTrack;
                         if (!track) return;
                         const card = track.querySelector('[data-inspiration-card]');
                         if (!card) return;
                         const step = card.offsetWidth + 16;
                         if (step > 0) {
                             this.inspirationIndex = Math.min(this.inspirationCount - 1, Math.max(0, Math.round(track.scrollLeft / step)));
                         }
                     }
                 }">
            @php
                $currentStreakWeeks = (int) ($streakStats['current'] ?? 0);
                $longestStreakWeeks = (int) ($streakStats['longest'] ?? 0);
                $thisWeekDone = !empty($streakStats['this_week_done']);
                $activeDaysThisWeek = (int) ($streakStats['active_days_this_week'] ?? 0);
                $todayFormatted = now()->locale('id')->isoFormat('dddd, D MMMM Y');

                $dailyQuotes = [
                    [
                        'quote' => 'Konsistensi kecil setiap minggu jauh lebih kuat daripada latihan berat yang hanya dilakukan sesekali.',
                        'author' => 'Filosofi Gerak Bugar.in',
                        'tag' => 'Konsistensi Mingguan',
                    ],
                    [
                        'quote' => 'Kamu tidak harus menjadi yang paling cepat hari ini—cukup hadir, bergerak, dan nikmati progresmu.',
                        'author' => 'Catatan Pelatih Komunitas',
                        'tag' => 'Mindset Atlet',
                    ],
                    [
                        'quote' => 'Energi terbaik datang setelah kamu memutuskan untuk melangkah keluar dan mulai berolahraga bersama teman.',
                        'author' => 'Komunitas Bugar.in',
                        'tag' => 'Semangat Komunitas',
                    ],
                    [
                        'quote' => 'Tubuh yang bugar dibangun dari kebiasaan sederhana yang dijaga dengan sabar dari pekan ke pekan.',
                        'author' => 'Panduan Hidup Aktif',
                        'tag' => 'Gaya Hidup Sehat',
                    ],
                    [
                        'quote' => 'Pemulihan yang cukup sama pentingnya dengan latihan yang intens. Dengarkan tubuhmu dan jaga ritmenya.',
                        'author' => 'Sport Recovery Note',
                        'tag' => 'Pemulihan & Ritme',
                    ],
                    [
                        'quote' => 'Setiap sesi latihan adalah investasi nyata untuk fokus, suasana hati, dan kesehatan jangka panjangmu.',
                        'author' => 'Jurnal Kebugaran',
                        'tag' => 'Investasi Tubuh',
                    ],
                    [
                        'quote' => 'Mulai dari satu jadwal minggu ini. Dari satu langkah kecil itulah kebiasaan olahraga terbentuk.',
                        'author' => 'Bugar.in Editorial',
                        'tag' => 'Langkah Pertama',
                    ],
                ];
                $quoteOfTheDay = $dailyQuotes[now()->dayOfYear % count($dailyQuotes)];

                $inspirationSports = [
                    [
                        'name' => 'Basketball',
                        'category' => 'Basket',
                        'tagline' => 'Ritme cepat, kerja sama tim, dan kelincahan di lapangan.',
                        'gradient' => 'from-blue-700 via-blue-600 to-cyan-500',
                        'badge' => 'Tim & Kardio',
                    ],
                    [
                        'name' => 'Running',
                        'category' => 'Lari',
                        'tagline' => 'Bangun daya tahan jantung dan nikmati lari pagi bersama komunitas.',
                        'gradient' => 'from-cyan-600 via-sky-600 to-blue-700',
                        'badge' => 'Endurance',
                    ],
                    [
                        'name' => 'Football',
                        'category' => 'Sepak Bola',
                        'tagline' => 'Strategi lapangan besar dan stamina penuh selama 90 menit.',
                        'gradient' => 'from-emerald-600 via-teal-600 to-cyan-600',
                        'badge' => 'Outdoor Team',
                    ],
                    [
                        'name' => 'Futsal',
                        'category' => 'Futsal',
                        'tagline' => 'Sentuhan cepat, refleks tajam, dan fun match setiap pekan.',
                        'gradient' => 'from-indigo-600 via-blue-600 to-sky-500',
                        'badge' => 'Indoor Favorit',
                    ],
                    [
                        'name' => 'Hiking',
                        'category' => 'Hiking',
                        'tagline' => 'Jelajahi jalur alam terbuka sambil melatih kekuatan kaki.',
                        'gradient' => 'from-teal-700 via-emerald-600 to-lime-600',
                        'badge' => 'Alam & Kekuatan',
                    ],
                    [
                        'name' => 'Padel',
                        'category' => 'Padel',
                        'tagline' => 'Olahraga raket modern yang seru, sosial, dan mudah dipelajari.',
                        'gradient' => 'from-sky-600 via-cyan-500 to-teal-500',
                        'badge' => 'Raket Sosial',
                    ],
                ];

                $educationTopics = [
                    [
                        'tag' => 'Warm Up & Stretching',
                        'title' => 'Pemanasan Dinamis 10 Menit Sebelum Mulai Latihan',
                        'summary' => 'Aktifkan sendi, tingkatkan suhu otot secara bertahap, dan kurangi risiko cedera sebelum sesi dimulai.',
                        'accent' => 'from-blue-600 to-cyan-500',
                        'badgeClass' => 'bg-blue-50 text-blue-700 border-blue-100',
                    ],
                    [
                        'tag' => 'Basic Sports Techniques',
                        'title' => 'Teknik Dasar Napas & Postur untuk Performa Stabil',
                        'summary' => 'Atur ritme pernapasan dan posisi tubuh agar tenaga lebih efisien sepanjang sesi latihan.',
                        'accent' => 'from-cyan-500 to-teal-500',
                        'badgeClass' => 'bg-cyan-50 text-cyan-700 border-cyan-100',
                    ],
                    [
                        'tag' => 'Recovery & Rest',
                        'title' => 'Pendinginan & Tidur Berkualitas untuk Pemulihan Otot',
                        'summary' => 'Beri waktu tubuh memperbaiki jaringan otot setelah sesi intens agar siap kembali aktif pekan depan.',
                        'accent' => 'from-emerald-500 to-teal-500',
                        'badgeClass' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
                    ],
                    [
                        'tag' => 'Healthy Sports Habits',
                        'title' => 'Hidrasi Cukup Sebelum, Saat, dan Sesudah Olahraga',
                        'summary' => 'Jaga keseimbangan cairan dan elektrolit tubuh untuk mencegah kram dan menjaga fokus.',
                        'accent' => 'from-lime-500 to-emerald-500',
                        'badgeClass' => 'bg-lime-50 text-lime-700 border-lime-200',
                    ],
                    [
                        'tag' => 'Beginner Sports Guide',
                        'title' => 'Panduan Pemula Memulai Rutinitas Olahraga Mingguan',
                        'summary' => 'Mulai dari intensitas ringan bersama komunitas suportif dan tingkatkan durasi secara bertahap.',
                        'accent' => 'from-indigo-600 to-blue-500',
                        'badgeClass' => 'bg-indigo-50 text-indigo-700 border-indigo-100',
                    ],
                ];
                $publishedEducationArticles = \App\Models\Content::query()
                    ->where('status', 'published')
                    ->orderByDesc('published_at')
                    ->limit(3)
                    ->get();
            @endphp

            {{-- 1. WELCOME SECTION --}}
            <div class="relative overflow-hidden rounded-3xl border border-blue-200/70 bg-gradient-to-br from-white via-[#F0F7FF] to-cyan-50/70 p-6 sm:p-8 shadow-xs">
                <div class="absolute -right-16 -top-16 w-64 h-64 rounded-full bg-cyan-400/15 blur-3xl pointer-events-none" aria-hidden="true"></div>
                <div class="absolute -bottom-20 left-1/4 w-56 h-56 rounded-full bg-blue-500/10 blur-3xl pointer-events-none" aria-hidden="true"></div>

                <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                    <div class="space-y-2.5 max-w-2xl">
                        <div class="inline-flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/90 border border-blue-200/80 text-blue-700 text-xs font-bold shadow-2xs">
                                <span class="w-2 h-2 rounded-full bg-[#10B981]"></span>
                                <span>{{ $todayFormatted }}</span>
                            </span>
                            @if($userCommunitiesCount > 0)
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-cyan-50 border border-cyan-200/80 text-cyan-800 text-xs font-semibold">
                                    {{ $userCommunitiesCount }} Komunitas Diikuti
                                </span>
                            @endif
                        </div>

                        <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 tracking-tight leading-tight">
                            Good to see you, {{ $user->name ?? 'Pegiat Olahraga' }}!
                        </h2>
                        <p class="text-sm sm:text-base text-slate-600 leading-relaxed">
                            Setiap gerakan kecil membawa kamu lebih dekat dengan versi terbaik dirimu.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 shrink-0">
                        <button type="button"
                                @click="setSection('eksplor')"
                                class="btn-primary text-xs sm:text-sm font-bold py-3 px-5 rounded-xl inline-flex items-center gap-2 shadow-sm cursor-pointer">
                            <span>Eksplor Komunitas</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                            </svg>
                        </button>
                        <button type="button"
                                @click="setSection('agenda')"
                                class="btn-outline text-xs sm:text-sm font-bold py-3 px-4 rounded-xl inline-flex items-center gap-2 bg-white/90 cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>Lihat Agenda</span>
                        </button>
                    </div>
                </div>
            </div>

            {{-- 2. WEEKLY STREAK HERO (PRIMARY FEATURE) & POIN GERAK / LEVEL GAMIFICATION --}}
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-stretch">
                {{-- Weekly Streak Hero --}}
                <div class="xl:col-span-7 relative overflow-hidden rounded-3xl border {{ $currentStreakWeeks > 0 ? 'border-emerald-200/90 bg-gradient-to-br from-white via-emerald-50/40 to-cyan-50/40' : 'border-blue-100 bg-gradient-to-br from-white via-[#F0F7FF]/60 to-cyan-50/50' }} p-6 sm:p-7 shadow-xs flex flex-col justify-between gap-6">
                    <div class="pointer-events-none absolute -right-12 -top-12 w-48 h-48 rounded-full {{ $currentStreakWeeks > 0 ? 'bg-[#10B981]/12' : 'bg-cyan-400/10' }} blur-3xl" aria-hidden="true"></div>

                    <div class="relative z-10 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                        <div class="space-y-2 min-w-0">
                            <div class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold uppercase tracking-wider border {{ $currentStreakWeeks > 0 ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-blue-50 border-blue-200 text-blue-700' }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 {{ $currentStreakWeeks > 0 ? 'text-orange-500' : 'text-blue-600' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                                </svg>
                                <span>Weekly Streak</span>
                            </div>

                            @if($currentStreakWeeks > 0)
                                <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                                    Keep Your Momentum!
                                </h3>
                                <p class="text-sm font-bold text-[#10B981]">
                                    {{ number_format($currentStreakWeeks, 0, ',', '.') }} Minggu Konsisten
                                </p>
                                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed max-w-xl">
                                    {{ $thisWeekDone
                                        ? 'Target minggu ini sudah terpenuhi. Pertahankan ritmemu dan terus jaga konsistensi olahraga!'
                                        : 'Pertahankan ritmemu dan ikuti aktivitas olahraga minggu ini agar streak tetap menyala.' }}
                                </p>
                            @else
                                <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                                    Mulai perjalanan konsistensimu!
                                </h3>
                                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed max-w-xl">
                                    Ikuti aktivitas olahraga untuk membangun streak pertamamu. Setiap pekan dengan kehadiran terverifikasi akan menyalakan streak mingguanmu.
                                </p>
                            @endif
                        </div>

                        {{-- Flame & Week Counter Pill --}}
                        <div class="flex items-center gap-3 self-start rounded-2xl border {{ $currentStreakWeeks > 0 ? 'border-orange-200 bg-white/95' : 'border-slate-200/80 bg-white/90' }} px-4 py-3 shadow-2xs shrink-0">
                            <div class="w-12 h-12 rounded-xl {{ $currentStreakWeeks > 0 ? 'bg-gradient-to-b from-amber-100 via-orange-100/80 to-orange-50 text-orange-500' : 'bg-slate-100 text-slate-400' }} flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M17.66 11.2c-.23-.3-.51-.56-.77-.82c-.67-.6-1.43-1.03-2.07-1.66C13.33 7.26 13 4.85 13.95 3c-.95.23-1.78.75-2.49 1.32c-2.59 2.08-3.61 5.75-2.39 8.9c.04.1.08.2.08.33c0 .22-.15.42-.35.5c-.23.1-.47.04-.66-.12a.6.6 0 0 1-.14-.17c-1.13-1.43-1.31-3.48-.55-5.12C5.78 10 4.87 12.3 5 14.47c.06.5.12 1 .29 1.5c.14.6.41 1.2.71 1.73c1.08 1.73 2.95 2.97 4.96 3.22c2.14.27 4.43-.12 6.07-1.6c1.83-1.66 2.47-4.32 1.53-6.6l-.13-.26c-.21-.46-.77-1.26-.77-1.26"/>
                                </svg>
                            </div>
                            <div>
                                <div class="text-2xl font-black tracking-tight tabular-nums leading-none {{ $currentStreakWeeks > 0 ? 'text-slate-900' : 'text-slate-400' }}">
                                    {{ number_format($currentStreakWeeks, 0, ',', '.') }}
                                </div>
                                <div class="text-[11px] font-bold uppercase tracking-wider {{ $currentStreakWeeks > 0 ? 'text-[#10B981]' : 'text-slate-400' }} mt-1">
                                    Minggu
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 7-Day ISO Weekly Activity Tracker (Senin - Minggu) --}}
                    <div class="relative z-10 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-slate-700">Aktivitas Minggu Berjalan (Senin – Minggu)</span>
                            <span class="inline-flex items-center gap-1.5 font-semibold {{ $thisWeekDone ? 'text-[#10B981]' : 'text-slate-500' }}">
                                @if($thisWeekDone)
                                    <span class="w-2 h-2 rounded-full bg-[#10B981]"></span>
                                    <span>Minggu ini aktif ({{ $activeDaysThisWeek }} hari tercatat)</span>
                                @else
                                    <span class="w-2 h-2 rounded-full bg-slate-300"></span>
                                    <span>Belum ada sesi terverifikasi minggu ini</span>
                                @endif
                            </span>
                        </div>

                        <div class="grid grid-cols-7 gap-1.5 sm:gap-2.5">
                            @foreach($weeklyStreakDays as $day)
                                @php
                                    $dayCardClasses = $day['completed']
                                        ? 'border-emerald-300 bg-[#10B981]/10 text-emerald-900 shadow-2xs'
                                        : ($day['is_today']
                                            ? 'border-blue-500 bg-blue-600 text-white shadow-xs'
                                            : 'border-slate-200/80 bg-white/80 text-slate-500');
                                    $dayIconClasses = $day['completed']
                                        ? 'bg-[#10B981] text-white'
                                        : ($day['is_today']
                                            ? 'bg-white/20 text-white'
                                            : 'bg-slate-100 text-slate-400');
                                @endphp
                                <div class="group rounded-2xl border {{ $dayCardClasses }} py-2.5 px-1 sm:p-3 text-center transition-all duration-200 hover:-translate-y-0.5 hover:shadow-xs cursor-default">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider {{ $day['is_today'] && !$day['completed'] ? 'text-blue-100' : ($day['completed'] ? 'text-emerald-700' : 'text-slate-400') }}">
                                        {{ $day['label'] }}
                                    </span>
                                    <span class="mx-auto mt-1.5 flex h-7 w-7 items-center justify-center rounded-full transition-transform duration-200 group-hover:scale-110 {{ $dayIconClasses }}">
                                        @if($day['completed'])
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        @elseif($day['is_today'])
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                            </svg>
                                        @else
                                            <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                        @endif
                                    </span>
                                    <span class="mt-1 hidden sm:block text-[10px] font-semibold {{ $day['is_today'] && !$day['completed'] ? 'text-white' : ($day['completed'] ? 'text-emerald-700' : 'text-slate-400') }}">
                                        {{ $day['completed'] ? 'Hadir' : ($day['is_today'] ? 'Hari Ini' : '—') }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Footer Strip --}}
                    <div class="relative z-10 pt-3 border-t border-slate-200/70 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500">
                            <span>Rekor terbaik: <strong class="text-slate-800">{{ number_format($longestStreakWeeks, 0, ',', '.') }} minggu</strong></span>
                            <span>Total hadir: <strong class="text-slate-800">{{ number_format($streakStats['sessions'] ?? 0, 0, ',', '.') }} sesi</strong></span>
                        </div>
                        <div class="flex items-center gap-2">
                            @if($canShowStreakQr && $todayJoinedSchedule)
                                <button type="button"
                                        @click="qrOpenModal({{ $todayJoinedSchedule->id }}, '{{ addslashes($todayJoinedSchedule->title) }}')"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] hover:bg-emerald-600 text-white text-xs font-bold px-3.5 py-2 shadow-2xs transition cursor-pointer">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                                    </svg>
                                    <span>QR Check-in Hari Ini</span>
                                </button>
                            @endif
                            <button type="button" @click="setSection('streak')" class="text-xs font-bold text-blue-600 hover:text-blue-700 inline-flex items-center gap-1 cursor-pointer">
                                <span>Detail Streak</span>
                                <span aria-hidden="true">&rarr;</span>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Unified Poin Gerak & Level Gamification Card --}}
                <div class="xl:col-span-5 flex flex-col gap-4">
                    <div class="flex-1 rounded-3xl border border-cyan-200/80 bg-gradient-to-br from-white via-blue-50/50 to-cyan-50/70 p-6 shadow-xs flex flex-col justify-between gap-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-cyan-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-[#84CC16]"></span>
                                    Poin Gerak &amp; Level
                                </span>
                                <div class="mt-2 flex items-baseline gap-2">
                                    <span class="text-3xl sm:text-4xl font-black tracking-tight text-slate-900 tabular-nums">
                                        {{ number_format($pointsStats['balance'] ?? ($user->total_points ?? 0), 0, ',', '.') }}
                                    </span>
                                    <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Poin Gerak</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    +{{ number_format($pointsStats['earned_this_month'] ?? 0, 0, ',', '.') }} poin didapat bulan ini
                                </p>
                            </div>
                            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-600 to-cyan-500 text-white flex items-center justify-center shadow-sm shrink-0" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                            </div>
                        </div>

                        {{-- Level Badge Component --}}
                        <div class="[&>.glass-card]:shadow-none [&>.glass-card]:bg-white/85 [&>.glass-card]:border-blue-100">
                            <x-user.level-badge :progress="$levelProgress ?? []" size="full" />
                        </div>

                        <div class="flex items-center justify-between gap-2 text-xs pt-1">
                            <a href="{{ route('user.history.points') }}" class="font-bold text-blue-600 hover:text-blue-700 inline-flex items-center gap-1">
                                <span>Riwayat Poin</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                            <button type="button" @click="setSection('leaderboard')" class="font-semibold text-slate-600 hover:text-blue-600 cursor-pointer">
                                Lihat Leaderboard &rarr;
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3. SPORTS INSPIRATION CAROUSEL ("Find Your Next Move") --}}
            <div class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-cyan-700">Sports Inspiration</span>
                        <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">Find Your Next Move</h3>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="scrollInspiration(-1)"
                                aria-label="Geser inspirasi olahraga ke kiri"
                                class="w-9 h-9 rounded-full border border-slate-200 bg-white hover:border-blue-300 hover:text-blue-600 text-slate-600 flex items-center justify-center transition shadow-2xs cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                            </svg>
                        </button>
                        <button type="button"
                                @click="scrollInspiration(1)"
                                aria-label="Geser inspirasi olahraga ke kanan"
                                class="w-9 h-9 rounded-full border border-slate-200 bg-white hover:border-blue-300 hover:text-blue-600 text-slate-600 flex items-center justify-center transition shadow-2xs cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div x-ref="inspirationTrack"
                     @scroll.debounce.80ms="syncInspirationIndex()"
                     class="flex gap-4 overflow-x-auto snap-x snap-mandatory pb-2 -mx-1 px-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach($inspirationSports as $sport)
                        <div data-inspiration-card
                             class="snap-start shrink-0 w-[82%] sm:w-[46%] lg:w-[31%] rounded-3xl bg-gradient-to-br {{ $sport['gradient'] }} p-6 text-white relative overflow-hidden shadow-sm hover:shadow-md transition-all duration-300 flex flex-col justify-between min-h-[200px] group">
                            <div class="pointer-events-none absolute -right-8 -bottom-8 w-36 h-36 rounded-full bg-white/10 group-hover:scale-110 transition-transform duration-300" aria-hidden="true"></div>
                            <div class="pointer-events-none absolute right-5 top-5 w-11 h-11 rounded-2xl bg-white/15 backdrop-blur-xs flex items-center justify-center" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                            </div>

                            <div class="relative z-10 pr-12">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-white/20 backdrop-blur-xs text-[10px] font-bold uppercase tracking-wider">
                                    {{ $sport['badge'] }}
                                </span>
                                <h4 class="mt-3 text-xl font-extrabold tracking-tight">{{ $sport['name'] }}</h4>
                                <p class="mt-1.5 text-xs text-white/90 leading-relaxed">{{ $sport['tagline'] }}</p>
                            </div>

                            <div class="relative z-10 pt-5">
                                <button type="button"
                                        @click="filterCategory = '{{ $sport['category'] }}'; setSection('eksplor')"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-white/20 hover:bg-white/30 backdrop-blur-xs px-3.5 py-2 text-xs font-bold text-white transition cursor-pointer">
                                    <span>Temukan Komunitas</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Pagination Dots --}}
                <div class="flex items-center justify-center gap-1.5 pt-1">
                    @foreach($inspirationSports as $idx => $sport)
                        <button type="button"
                                @click="goToInspiration({{ $idx }})"
                                aria-label="Pilih {{ $sport['name'] }}"
                                :class="inspirationIndex === {{ $idx }} ? 'w-6 bg-blue-600' : 'w-2 bg-slate-300 hover:bg-slate-400'"
                                class="h-2 rounded-full transition-all duration-200 cursor-pointer"></button>
                    @endforeach
                </div>
            </div>

            {{-- 4. DAILY MOTIVATION ("Your Daily Motivation") --}}
            <div class="relative overflow-hidden rounded-3xl border border-blue-100 bg-gradient-to-r from-[#F0F7FF] via-white to-cyan-50/70 p-6 sm:p-7 shadow-xs">
                <div class="flex flex-col sm:flex-row sm:items-center gap-5">
                    <div class="w-12 h-12 rounded-2xl bg-blue-600 text-white flex items-center justify-center shrink-0 shadow-xs" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-700">Your Daily Motivation</span>
                            <span class="text-[11px] font-semibold text-cyan-700 bg-cyan-50 border border-cyan-100 px-2 py-0.5 rounded-full">
                                {{ $quoteOfTheDay['tag'] }}
                            </span>
                        </div>
                        <blockquote class="text-base sm:text-lg font-bold text-slate-900 leading-snug">
                            &ldquo;{{ $quoteOfTheDay['quote'] }}&rdquo;
                        </blockquote>
                        <p class="text-xs font-medium text-slate-500">— {{ $quoteOfTheDay['author'] }}</p>
                    </div>
                </div>
            </div>

            {{-- 5. YOUR UPCOMING ACTIVITIES (JADWAL & EVENT) --}}
            <div class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Agenda &amp; Kegiatan</span>
                        <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">Your Upcoming Activities</h3>
                    </div>
                    <div class="flex items-center gap-3 text-xs font-bold">
                        <button type="button" @click="setSection('agenda')" class="text-blue-600 hover:underline cursor-pointer">Kalender Jadwal &rarr;</button>
                        <button type="button" @click="setSection('events')" class="text-cyan-700 hover:underline cursor-pointer">Semua Event &rarr;</button>
                    </div>
                </div>

                @if($events->isEmpty() && $schedules->isEmpty())
                    <div class="glass-card rounded-3xl border border-slate-200/80 p-8 sm:p-10 text-center space-y-3">
                        <div class="mx-auto w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <p class="text-sm font-bold text-slate-800">Belum ada aktivitas mendatang.</p>
                        <p class="text-xs text-slate-500 max-w-md mx-auto">Jelajahi komunitas olahraga di sekitarmu untuk menemukan jadwal latihan rutin dan event seru.</p>
                        <div>
                            <button type="button" @click="setSection('eksplor')" class="btn-primary text-xs font-bold py-2.5 px-4 rounded-xl cursor-pointer">
                                Jelajahi Komunitas
                            </button>
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        {{-- Column 1: Jadwal Latihan Rutin --}}
                        <div class="glass-card rounded-2xl p-6 border border-slate-200/80 shadow-xs flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                                    <div>
                                        <h4 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            <span>Jadwal Latihan Mendatang</span>
                                        </h4>
                                        <p class="text-xs text-slate-500 mt-0.5">Sesi latihan rutin bersama komunitas</p>
                                    </div>
                                    <button type="button" @click="setSection('agenda')" class="text-xs font-bold text-blue-600 hover:underline cursor-pointer">
                                        Buka Kalender &rarr;
                                    </button>
                                </div>

                                @if($schedules->isEmpty())
                                    <div class="py-8 text-center text-xs text-slate-400">Belum ada aktivitas mendatang untuk jadwal latihan.</div>
                                @else
                                    <div class="space-y-3">
                                        @foreach($schedules->take(3) as $sch)
                                            @php
                                                $schKey = \App\Models\Schedule::class . '-' . $sch->id;
                                                $schParticipant = $userParticipants[$schKey] ?? null;
                                                $schAgendaItem = $agendaItemsById['schedule-' . $sch->id] ?? null;
                                                $schDateFormatted = $sch->date ? $sch->date->locale('id')->isoFormat('ddd, D MMM') : $sch->dayLabel();
                                                $isFull = $sch->isFull();
                                                $schRemaining = $sch->remainingSlots();
                                            @endphp
                                            <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/60 hover:bg-white hover:border-blue-200 transition-all space-y-2.5">
                                                <div class="flex items-start justify-between gap-3">
                                                    <div class="min-w-0">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="text-[10px] font-bold text-cyan-600 uppercase tracking-wider">
                                                                {{ $schDateFormatted }} &bull; {{ substr($sch->start_time, 0, 5) }}–{{ substr($sch->end_time, 0, 5) }} WIB
                                                            </span>
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold border {{ $sch->levelBadgeClass() }}">
                                                                {{ $sch->levelLabel() }}
                                                            </span>
                                                            @if($sch->streak_enabled)
                                                                <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-bold">
                                                                    Streak
                                                                </span>
                                                            @endif
                                                        </div>
                                                        <h5 class="text-xs font-bold text-slate-900 truncate mt-1">{{ $sch->title }}</h5>
                                                        <p class="text-[11px] text-slate-500 truncate mt-0.5">
                                                            {{ $sch->community?->name ?? 'Komunitas' }} &bull; {{ $sch->location ?? 'Lokasi belum ditentukan' }}
                                                        </p>
                                                    </div>
                                                </div>

                                                <div class="flex items-center justify-between gap-2 flex-wrap pt-2 border-t border-slate-100">
                                                    <div class="flex items-center gap-2 flex-wrap text-[11px] text-slate-500">
                                                        <span>{{ $sch->capacity !== null ? "Sisa {$schRemaining}/{$sch->capacity} slot" : 'Kuota bebas' }}</span>
                                                        @if($sch->maps_url)
                                                            <a href="{{ $sch->maps_url }}" target="_blank" rel="noopener noreferrer"
                                                               class="font-semibold text-blue-600 hover:underline inline-flex items-center gap-0.5">
                                                                <span>Peta</span>
                                                            </a>
                                                        @endif
                                                    </div>

                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        @if($schAgendaItem)
                                                            <button type="button"
                                                                    @click="openScheduleDetail(@js($schAgendaItem))"
                                                                    class="text-[11px] font-semibold text-blue-600 hover:text-blue-700 bg-blue-50 px-2.5 py-1.5 rounded-lg border border-blue-100 cursor-pointer">
                                                                Lihat Detail
                                                            </button>
                                                        @endif

                                                        @if($schParticipant)
                                                            <span class="inline-flex items-center gap-1 text-[11px] font-semibold {{ $schParticipant->status === 'waiting_list' ? 'text-amber-700 bg-amber-50 border-amber-100' : 'text-emerald-700 bg-emerald-50 border-emerald-100' }} rounded-lg px-2.5 py-1.5 border">
                                                                <span>{{ $schParticipant->status === 'waiting_list' ? 'Waiting List' : 'Sudah Ikut' }}</span>
                                                            </span>
                                                            @if(in_array($schParticipant->status, \App\Models\Participant::CANCELLABLE_STATUSES, true) && !$sch->isFinished())
                                                                <form method="POST" action="{{ route('user.participation.cancel') }}" class="m-0" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan keikutsertaan dalam jadwal ini?')">
                                                                    @csrf
                                                                    <input type="hidden" name="type" value="schedule">
                                                                    <input type="hidden" name="id" value="{{ $sch->id }}">
                                                                    <button type="submit" class="text-[11px] font-semibold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 px-2.5 py-1.5 rounded-lg border border-slate-200 cursor-pointer">
                                                                        Batalkan
                                                                    </button>
                                                                </form>
                                                            @endif
                                                        @elseif($isFull)
                                                            <button type="button" disabled
                                                                    class="inline-flex items-center text-[11px] font-bold text-slate-500 bg-slate-200 rounded-lg px-2.5 py-1.5 cursor-not-allowed">
                                                                Penuh
                                                            </button>
                                                        @else
                                                            <form method="POST" action="{{ route('user.schedules.join', $sch) }}" class="m-0">
                                                                @csrf
                                                                <button type="submit" class="btn-primary text-[11px] py-1.5 px-3 rounded-lg">Ikuti</button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Column 2: Event Mendatang --}}
                        <div class="glass-card rounded-2xl p-6 border border-slate-200/80 shadow-xs flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                                    <div>
                                        <h4 class="text-base font-bold text-slate-900 tracking-tight flex items-center gap-2">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                            <span>Event Olahraga Mendatang</span>
                                        </h4>
                                        <p class="text-xs text-slate-500 mt-0.5">Kompetisi, turnamen, dan fun gathering terbuka</p>
                                    </div>
                                    <button type="button" @click="setSection('events')" class="text-xs font-bold text-blue-600 hover:underline cursor-pointer">
                                        Semua Event &rarr;
                                    </button>
                                </div>

                                @if($events->isEmpty())
                                    <div class="py-8 text-center text-xs text-slate-400">Belum ada aktivitas mendatang untuk event olahraga.</div>
                                @else
                                    <div class="space-y-3">
                                        @foreach($events->take(3) as $ev)
                                            @php
                                                $evKey = \App\Models\Event::class . '-' . $ev->id;
                                                $evParticipant = $userParticipants[$evKey] ?? null;
                                            @endphp
                                            <div class="p-3.5 rounded-xl border border-slate-100 bg-slate-50/60 hover:bg-white hover:border-blue-200 transition-all flex items-center justify-between gap-3">
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <span class="text-[10px] font-bold text-blue-600 uppercase tracking-wider">
                                                            {{ $ev->event_date ? \Carbon\Carbon::parse($ev->event_date)->translatedFormat('d M Y') : 'Mendatang' }}
                                                        </span>
                                                        @if($evParticipant)
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[9px] font-bold text-emerald-700">
                                                                Terdaftar
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <h5 class="text-xs font-bold text-slate-900 truncate mt-1">{{ $ev->title }}</h5>
                                                    <p class="text-[11px] text-slate-500 truncate mt-0.5">
                                                        {{ $ev->community?->name ?? 'Komunitas' }} &bull; {{ $ev->location ?? 'Lokasi via Maps' }}
                                                    </p>
                                                </div>
                                                <button type="button" @click="setSection('events')" class="flex-shrink-0 text-[11px] font-semibold text-blue-600 hover:text-blue-700 bg-blue-50 px-2.5 py-1.5 rounded-lg border border-blue-100 cursor-pointer">
                                                    Detail
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- 6. SPORT EDUCATION ("Learn Something New") --}}
            <div class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Sport Education</span>
                        <h3 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">Learn Something New</h3>
                    </div>
                    <button type="button" @click="setSection('edukasi')" class="text-xs font-bold text-blue-600 hover:underline inline-flex items-center gap-1 cursor-pointer">
                        <span>Lihat Semua Edukasi</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </div>

                @if($publishedEducationArticles->isNotEmpty())
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        @foreach($publishedEducationArticles as $article)
                            @php
                                $topic = $educationTopics[$loop->index % count($educationTopics)];
                            @endphp
                            <a href="{{ route('user.edukasi.show', $article->slug) }}"
                               class="glass-card rounded-2xl overflow-hidden border border-slate-200/80 hover:border-blue-300 hover:-translate-y-0.5 transition-all flex flex-col group">
                                <div class="h-2 bg-gradient-to-r {{ $topic['accent'] }}"></div>
                                <div class="p-5 flex flex-col flex-1 justify-between gap-4">
                                    <div>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[10px] font-bold uppercase tracking-wider {{ $topic['badgeClass'] }}">
                                            {{ $article->type ? ucfirst($article->type) : $topic['tag'] }}
                                        </span>
                                        <h4 class="mt-3 text-sm font-bold text-slate-900 group-hover:text-blue-600 transition-colors leading-snug">
                                            {{ $article->title }}
                                        </h4>
                                        <p class="mt-1.5 text-xs text-slate-500 line-clamp-2 leading-relaxed">
                                            {{ $article->excerpt ?: \Illuminate\Support\Str::limit($article->body, 110) }}
                                        </p>
                                    </div>
                                    <span class="text-xs font-bold text-blue-600 inline-flex items-center gap-1">
                                        <span>Baca Selengkapnya</span>
                                        <span class="group-hover:translate-x-0.5 transition-transform" aria-hidden="true">&rarr;</span>
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach(array_slice($educationTopics, 0, 3) as $topic)
                            <div class="glass-card rounded-2xl overflow-hidden border border-slate-200/80 flex flex-col">
                                <div class="h-2 bg-gradient-to-r {{ $topic['accent'] }}"></div>
                                <div class="p-5 flex flex-col flex-1 justify-between gap-3">
                                    <div>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[10px] font-bold uppercase tracking-wider {{ $topic['badgeClass'] }}">
                                            {{ $topic['tag'] }}
                                        </span>
                                        <h4 class="mt-3 text-sm font-bold text-slate-900 leading-snug">{{ $topic['title'] }}</h4>
                                        <p class="mt-1.5 text-xs text-slate-500 leading-relaxed">{{ $topic['summary'] }}</p>
                                    </div>
                                    <a href="{{ route('user.edukasi.index') }}" class="text-xs font-bold text-blue-600 hover:underline inline-flex items-center gap-1">
                                        <span>Jelajahi Topik Edukasi</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- 7. KOMUNITAS TERBAIK & TERPOPULER SHOWCASE --}}
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 21h8m-4-4v4m-5-9a5 5 0 01-5-5h4m10 5a5 5 0 005-5h-4M7 4h10v5a5 5 0 01-10 0V4z"/>
                            </svg>
                            <span>Komunitas Terbaik &amp; Terpopuler</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Pilihan klub teratas berdasarkan status verifikasi dan jumlah anggota terbanyak</p>
                    </div>
                    <a href="{{ route('user.explore') }}" class="text-xs font-bold text-blue-600 hover:text-blue-700 flex items-center gap-1 group shrink-0">
                        <span>Buka Direktori ({{ $totalCommunitiesCount }})</span>
                        <span class="group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                    </a>
                </div>

                @if($topCommunities->isEmpty())
                    <div class="glass-card rounded-2xl p-10 text-center max-w-md mx-auto">
                        <p class="text-sm font-semibold text-slate-700">Belum ada komunitas terdaftar saat ini.</p>
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach($topCommunities as $comm)
                            @php
                                $commCategory = strtolower($comm->sport_category ?? '');
                                $sportCoverClass = match($commCategory) {
                                    'futsal'    => 'sport-cover-futsal',
                                    'basket', 'basketball' => 'sport-cover-basket',
                                    'badminton' => 'sport-cover-badminton',
                                    'lari', 'running' => 'sport-cover-lari',
                                    'renang', 'swimming' => 'sport-cover-renang',
                                    'yoga'      => 'sport-cover-yoga',
                                    default     => 'sport-cover-default',
                                };
                            @endphp
                            <div class="community-card flex flex-col h-full bg-white rounded-2xl border border-slate-200/80 shadow-xs hover:shadow-md transition-all">
                                {{-- Cover Image --}}
                                <a href="{{ route('user.communities.show', $comm->id) }}" class="community-card__cover {{ $sportCoverClass }} relative h-40 overflow-hidden rounded-t-2xl block group cursor-pointer">
                                    @if($comm->cover_image)
                                        <img src="{{ \Illuminate\Support\Str::startsWith($comm->cover_image, ['http://', 'https://']) ? $comm->cover_image : \Illuminate\Support\Facades\Storage::url($comm->cover_image) }}"
                                             alt="{{ $comm->name }}"
                                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                             onerror="this.style.display='none'">
                                    @endif
                                    <div class="community-card__overlay"></div>
                                    <span class="community-card__badge">{{ ucfirst($comm->sport_category ?? 'Olahraga') }}</span>
                                    @if($comm->verification_status === 'verified')
                                        <span class="absolute top-3 right-3 bg-blue-600/95 backdrop-blur-xs text-white text-[10px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-xs">
                                            <svg class="w-3 h-3 text-cyan-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                            Terverifikasi
                                        </span>
                                    @endif
                                </a>

                                <div class="community-card__body p-5 flex flex-col flex-grow justify-between">
                                    <div>
                                        <div class="flex items-start justify-between gap-2">
                                            <h4 class="text-sm font-bold text-slate-900 leading-snug">
                                                <a href="{{ route('user.communities.show', $comm->id) }}" class="hover:text-blue-600 transition-colors">
                                                    {{ $comm->name }}
                                                </a>
                                            </h4>
                                            @if($comm->city)
                                                <span class="inline-flex items-center gap-1 text-[11px] font-medium text-slate-400 flex-shrink-0">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                    </svg>
                                                    {{ $comm->city }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-xs text-slate-500 mt-1.5 line-clamp-2 leading-relaxed">
                                            {{ $comm->description ?? 'Komunitas olahraga aktif yang terbuka untuk anggota baru dan sesi latihan rutin bersama.' }}
                                        </p>
                                    </div>

                                    {{-- Meta: Members, Sesi, Event --}}
                                    <div class="community-card__meta mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                                        <span class="inline-flex items-center gap-1 font-semibold text-slate-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            {{ $comm->members_count ?? 0 }} anggota
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-cyan-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            {{ $comm->schedules_count ?? 0 }} sesi
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            {{ $comm->events_count ?? 0 }} event
                                        </span>
                                    </div>
                                </div>

                                {{-- Card Footer --}}
                                <div class="community-card__footer p-4 bg-slate-50/70 border-t border-slate-100 rounded-b-2xl flex items-center justify-between gap-2 flex-wrap">
                                    <span class="text-[11px] font-medium text-slate-400">{{ $comm->followers_count ?? 0 }} pengikut</span>
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('user.communities.show', $comm->id) }}"
                                           class="text-[11px] font-bold text-blue-600 hover:text-blue-700 bg-blue-50 hover:bg-blue-100 px-2.5 py-1.5 rounded-lg border border-blue-100 transition-colors">
                                            Lihat Detail
                                        </a>
                                        @if(in_array($comm->id, $followedCommunityIds, true))
                                            <form method="POST" action="{{ route('user.communities.unfollow', $comm) }}">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn-outline text-[11px] py-1.5 px-3 rounded-lg inline-flex items-center gap-1">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                    </svg>
                                                    <span>Mengikuti</span>
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('user.communities.follow', $comm) }}">
                                                @csrf
                                                <button type="submit" class="btn-primary text-[11px] py-1.5 px-3 rounded-lg">Ikuti Klub</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- 8. Pintasan Cepat Fitur --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
               <div @click="setSection('agenda')" class="glass-card rounded-2xl p-5 border border-slate-200/80 shadow-xs cursor-pointer hover:border-blue-300 transition-all flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0 border border-blue-100">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-900">Agenda Kalender Latihan</h4>
                        <p class="text-xs text-slate-500 mt-0.5">Cek agenda latihan harian, sesi fun match, dan jadwal turnamen.</p>
                    </div>
                </div>
                <div @click="setSection('bmi')" class="glass-card rounded-2xl p-5 border border-slate-200/80 shadow-xs cursor-pointer hover:border-emerald-300 transition-all flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0 border border-emerald-100">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>
                        </svg>
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-900">Kalkulator Body Mass Index (BMI)</h4>
                        <p class="text-xs text-slate-500 mt-0.5">Hitung status gizi standar Kemenkes RI (Laki-laki &amp; Perempuan) dan berat badan ideal.</p>
                    </div>
                </div>
            </div>

        </section>

        {{-- ============================================================
            MODUL EKSPLORASI KOMUNITAS (TAB SIDEBAR)
            ============================================================ --}}
        <section x-show="activeSection === 'eksplor'" x-cloak class="space-y-6">
           <div class="space-y-8">
                @if(auth()->check() && auth()->user()->isJoinBlocked())
                    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-3 shadow-xs">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <div>
                            <strong class="font-bold text-sm block mb-0.5">Pendaftaran Jadwal Dibatasi Sementara</strong>
                            Akun Anda sedang dibatasi dari mendaftar ke jadwal hingga <strong>{{ auth()->user()->join_blocked_until->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y, H:i') }} WIB</strong> karena akumulasi ketidakhadiran (no-show).
                        </div>
                    </div>
                @endif

                <!-- Hero Header: Human & Editorial -->
                <div>
                    <div class="flex flex-col md:flex-row md:items-end justify-between gap-5">
                        <div class="max-w-2xl">
                            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-blue-50 border border-blue-200/80 text-blue-700 text-xs font-bold mb-3 shadow-2xs">
                                <span class="w-2 h-2 rounded-full bg-blue-600 animate-pulse"></span>
                                <span>Eksplorasi Komunitas Lokal</span>
                            </div>
                            <h2 class="text-3xl sm:text-4xl font-extrabold text-slate-900 tracking-tight leading-tight">
                                Temukan Ritme &amp; Rekan Olahragamu
                            </h2>
                            <p class="text-slate-600 text-sm sm:text-base mt-2 leading-relaxed">
                                Bergabunglah dalam sesi lari pagi, fun match badminton, futsal, renang, atau yoga bersama pegiat olahraga di sekitarmu.
                            </p>
                        </div>

                        {{-- Highlight Sesi Aktif --}}
                        <div class="flex items-center gap-3 px-4 py-3 rounded-2xl bg-white border border-slate-200/90 shadow-xs self-start md:self-auto">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-cyan-500 flex items-center justify-center text-white shadow-xs">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                            </div>
                            <div>
                                <span class="text-xs font-semibold text-slate-500 block leading-tight">Aktivitas Pekan Ini</span>
                                <span class="text-sm font-extrabold text-slate-900 leading-tight">{{ $totalActiveSessions ?? 0 }} Sesi Terjadwal</span>
                            </div>
                        </div>
                    </div>
                </div>

                @if(session('error'))
                    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between shadow-xs">
                        <div class="flex items-center gap-2.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-rose-600 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                            </svg>
                            <span>{{ session('error') }}</span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="text-rose-600 hover:text-rose-800 font-bold p-1" aria-label="Tutup pesan">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                @endif

                @if(session('success'))
                    <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between shadow-xs">
                        <div class="flex items-center gap-2.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-emerald-600 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                            </svg>
                            <span>{{ session('success') }}</span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800 font-bold p-1" aria-label="Tutup pesan">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                @endif

                @if(session('info'))
                    <div class="p-4 rounded-2xl bg-blue-50 border border-blue-200 text-blue-800 text-xs font-semibold flex items-center justify-between shadow-xs">
                        <div class="flex items-center gap-2.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                            </svg>
                            <span>{{ session('info') }}</span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="text-blue-600 hover:text-blue-800 font-bold p-1" aria-label="Tutup pesan">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                @endif

                <!-- Main Grid: Filter Aside & Community Cards -->
                @php
                    $exploreCommunities = $communities ?? collect();
                    $exploreMeta = $exploreCommunities->map(fn($c) => [
                        'id' => $c->id,
                        'name' => strtolower($c->name ?? ''),
                        'cat' => strtolower(trim($c->sport_category ?? '')),
                        'city' => strtolower($c->city ?? ''),
                    ])->values();
                @endphp
                <div class="grid grid-cols-1 lg:grid-cols-4 gap-8 items-start"
                    x-data="{
                        exploreSearch: '',
                        exploreCity: '',
                        exploreCategories: [],
                        explorePage: 1,
                        explorePerPage: 6,
                        exploreMeta: @js($exploreMeta),
                        showExploreFilterDropdown: false,
                        exploreScheduleModalOpen: false,
                        exploreModalSchedule: null,
                        init() {
                            this.$watch('exploreSearch', () => { this.explorePage = 1; });
                            this.$watch('exploreCity', () => { this.explorePage = 1; });
                            this.$watch('exploreCategories', () => { this.explorePage = 1; });
                        },
                        get exploreFilteredIds() {
                            const q = (this.exploreSearch || '').toLowerCase().trim();
                            const city = this.exploreCity || '';
                            const cats = this.exploreCategories || [];
                            return this.exploreMeta
                                .filter(c => {
                                    const matchSearch = !q || c.name.includes(q) || c.cat.includes(q) || c.city.includes(q);
                                    const matchCity = !city || c.city === city;
                                    const matchCat = cats.length === 0 || cats.includes(c.cat);
                                    return matchSearch && matchCity && matchCat;
                                })
                                .map(c => c.id);
                        },
                        get exploreTotalFiltered() {
                            return this.exploreFilteredIds.length;
                        },
                        get exploreTotalPages() {
                            return Math.max(1, Math.ceil(this.exploreTotalFiltered / this.explorePerPage));
                        },
                        get explorePageIds() {
                            const safePage = Math.min(Math.max(1, this.explorePage), this.exploreTotalPages);
                            const start = (safePage - 1) * this.explorePerPage;
                            return this.exploreFilteredIds.slice(start, start + this.explorePerPage);
                        },
                        get exploreRangeStart() {
                            if (this.exploreTotalFiltered === 0) return 0;
                            const safePage = Math.min(Math.max(1, this.explorePage), this.exploreTotalPages);
                            return (safePage - 1) * this.explorePerPage + 1;
                        },
                        get exploreRangeEnd() {
                            if (this.exploreTotalFiltered === 0) return 0;
                            const safePage = Math.min(Math.max(1, this.explorePage), this.exploreTotalPages);
                            return Math.min(this.exploreTotalFiltered, safePage * this.explorePerPage);
                        },
                        get explorePageNumbers() {
                            const total = this.exploreTotalPages;
                            const current = Math.min(Math.max(1, this.explorePage), total);
                            if (total <= 7) {
                                return Array.from({ length: total }, (_, i) => i + 1);
                            }
                            const pages = [1];
                            if (current > 3) pages.push('...');
                            const start = Math.max(2, current - 1);
                            const end = Math.min(total - 1, current + 1);
                            for (let p = start; p <= end; p++) pages.push(p);
                            if (current < total - 2) pages.push('...');
                            pages.push(total);
                            return pages;
                        },
                        isExploreCardVisible(id) {
                            return this.explorePageIds.includes(id);
                        },
                        setExplorePage(page) {
                            if (typeof page !== 'number') return;
                            this.explorePage = Math.min(Math.max(1, page), this.exploreTotalPages);
                            this.$nextTick(() => {
                                if (this.$refs.exploreGridTop) {
                                    this.$refs.exploreGridTop.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                }
                            });
                        },
                        openExploreScheduleModal(data) {
                            this.exploreModalSchedule = data;
                            this.exploreScheduleModalOpen = true;
                            if (data.availabilityUrl) {
                                fetch(data.availabilityUrl)
                                    .then(res => res.json())
                                    .then(res => {
                                        if (this.exploreModalSchedule && this.exploreModalSchedule.id === data.id) {
                                            this.exploreModalSchedule.registeredCount = res.registered_count;
                                            this.exploreModalSchedule.remaining = res.remaining;
                                            this.exploreModalSchedule.capacity = res.capacity;
                                            this.exploreModalSchedule.isFull = res.is_full;
                                        }
                                    })
                                    .catch(() => {});
                            }
                        },
                        resetExploreFilters() {
                            this.exploreSearch = '';
                            this.exploreCity = '';
                            this.exploreCategories = [];
                            this.explorePage = 1;
                        }
                    }">

                    <!-- Filter Aside -->
                    <aside class="lg:col-span-1 space-y-6">
                        <div class="glass-card rounded-2xl p-5 space-y-5">
                            <div class="flex items-center justify-between pb-3.5 border-b border-slate-100">
                                <div class="flex items-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                                    </svg>
                                    <span class="font-bold text-slate-900 text-sm">Cari Komunitas</span>
                                </div>
                                <button type="button" @click="resetExploreFilters()" class="text-xs font-semibold text-blue-600 hover:text-blue-700 hover:underline cursor-pointer">
                                    Reset
                                </button>
                            </div>

                            <!-- Search keyword -->
                            <div class="space-y-1.5">
                                <label class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Pencarian</label>
                                <div class="relative">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                                    </svg>
                                    <input type="text" x-model="exploreSearch" placeholder="Nama komunitas atau kota..." class="glass-input w-full pl-8 pr-3 py-2 text-xs rounded-xl text-slate-700">
                                </div>
                            </div>

                            <!-- Toggle Dropdown Filter (Kota & Kategori) -->
                            <div class="pt-1">
                                <button type="button"
                                        @click="showExploreFilterDropdown = !showExploreFilterDropdown"
                                        :aria-expanded="showExploreFilterDropdown"
                                        class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-slate-50 hover:bg-blue-50/70 border border-slate-200/80 text-xs font-bold text-slate-700 transition-colors cursor-pointer">
                                    <span class="flex items-center gap-2">
                                        <span>Filter Kota &amp; Kategori</span>
                                        <span x-show="exploreCity !== '' || exploreCategories.length > 0"
                                            class="w-2 h-2 rounded-full bg-blue-600"></span>
                                    </span>
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                        class="w-4 h-4 text-slate-500 transition-transform duration-300 ease-out"
                                        :class="showExploreFilterDropdown ? 'rotate-180' : ''"
                                        fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div class="grid transition-[grid-template-rows,opacity] duration-300 ease-out"
                                    :class="showExploreFilterDropdown ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0 pointer-events-none'">
                                    <div class="overflow-hidden">
                                        <div class="space-y-5 pt-4">
                                            <!-- Kota / Wilayah Filter -->
                                            <div class="space-y-1.5 pt-3 border-t border-slate-100">
                                                <label class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Kota / Wilayah</label>
                                                <select x-model="exploreCity" class="glass-input w-full px-3 py-2 text-xs rounded-xl text-slate-700 font-medium">
                                                    <option value="">Semua Wilayah</option>
                                                    @foreach($cities ?? [] as $city)
                                                        <option value="{{ strtolower($city) }}">{{ ucfirst($city) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>

                                            <!-- Kategori Olahraga Checklist -->
                                            <div class="space-y-2 pt-3 border-t border-slate-100">
                                                <label class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Kategori Olahraga</label>
                                                <div class="space-y-1.5 text-xs max-h-56 overflow-y-auto custom-scrollbar pr-1">
                                                    @php
                                                        [$otherCats, $regularCats] = collect($sportCategories ?? [])->partition(fn($cat) => strtolower(trim($cat)) === 'other');
                                                        $sortedCategories = $regularCats->concat($otherCats);
                                                    @endphp
                                                    @foreach($sortedCategories as $cat)
                                                        @php $catLower = strtolower(trim($cat)); @endphp
                                                        <label class="flex items-center justify-between p-1.5 rounded-lg hover:bg-blue-50/50 cursor-pointer transition-colors text-slate-700">
                                                            <span class="flex items-center gap-2.5">
                                                                <input type="checkbox"
                                                                    value="{{ $catLower }}"
                                                                    x-model="exploreCategories"
                                                                    class="rounded text-blue-600 focus:ring-blue-500 w-3.5 h-3.5 cursor-pointer">
                                                                <span class="font-medium">{{ ucfirst($cat) }}</span>
                                                            </span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Bantuan / Host Baru -->
                            <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-100 text-xs space-y-1.5">
                                <span class="font-bold text-blue-900 block">Punya Komunitas?</span>
                                <p class="text-[11px] text-blue-700 leading-relaxed">Daftarkan komunitasmu dan undang atlet lokal untuk bergabung.</p>
                                <a href="{{ route('auth.penyedia-komunitas.register') }}" class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-600 hover:text-blue-800 hover:underline pt-0.5">
                                    <span>Daftar sebagai Penyelenggara</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                                    </svg>
                                </a>
                            </div>
                        </div>
                    </aside>

                    <!-- Community Cards Grid -->
                    <div class="lg:col-span-3 space-y-6" x-ref="exploreGridTop">
                        <!-- Result Count Bar -->
                        <div class="glass-card rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                <span class="text-xs font-bold text-slate-700">
                                    Menampilkan <span x-text="exploreRangeStart"></span> - <span x-text="exploreRangeEnd"></span> dari total <span x-text="exploreTotalFiltered"></span> Komunitas Aktif
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span x-show="exploreTotalPages > 1" x-cloak class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-blue-50 border border-blue-100 text-[11px] font-bold text-blue-700">
                                    Halaman <span class="mx-1" x-text="explorePage"></span> / <span class="ml-1" x-text="exploreTotalPages"></span>
                                </span>
                                <span class="text-[11px] text-slate-400 font-medium">Bugar.in Verified Communities</span>
                            </div>
                        </div>

                        @if($exploreCommunities->isEmpty())
                            <div class="glass-card rounded-2xl p-12 text-center max-w-md mx-auto">
                                <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4 border border-blue-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                                    </svg>
                                </div>
                                <h4 class="text-base font-bold text-slate-900 mb-1">Belum Ada Komunitas Terdaftar</h4>
                                <p class="text-xs text-slate-500 leading-relaxed">Komunitas olahraga baru akan muncul di sini setelah didaftarkan oleh host.</p>
                            </div>
                        @else
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                                @foreach($exploreCommunities as $comm)
                                    @php
                                        $commName = strtolower($comm->name ?? '');
                                        $commCat = strtolower(trim($comm->sport_category ?? ''));
                                        $commCity = strtolower($comm->city ?? '');

                                        $sportCoverClass = match($commCat) {
                                            'futsal'                => 'sport-cover-futsal',
                                            'basket', 'basketball'  => 'sport-cover-basket',
                                            'badminton'             => 'sport-cover-badminton',
                                            'lari', 'running'       => 'sport-cover-lari',
                                            'renang', 'swimming'    => 'sport-cover-renang',
                                            'yoga', 'pilates'       => 'sport-cover-yoga',
                                            default                 => 'sport-cover-default',
                                        };

                                        $hasCustomCover = !empty($comm->cover_image);
                                        $isMember = $comm->members()->where('user_id', auth()->id())->exists();
                                    @endphp

                                    <div x-show="isExploreCardVisible({{ $comm->id }})" class="community-card flex flex-col justify-between">

                                        <div>
                                            <!-- Cover Image & Sport Category Badge -->
                                            <a href="{{ route('user.communities.show', $comm->id) }}" class="relative h-40 overflow-hidden {{ $sportCoverClass }} block group cursor-pointer">
                                                @if($hasCustomCover)
                                                    <img src="{{ \Illuminate\Support\Str::startsWith($comm->cover_image, ['http://', 'https://']) ? $comm->cover_image : \Illuminate\Support\Facades\Storage::url($comm->cover_image) }}"
                                                        alt="{{ $comm->name }}"
                                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                                        loading="lazy"
                                                        onerror="this.style.display='none'">
                                                @endif

                                                <span class="absolute top-3 left-3 px-3 py-1 rounded-full bg-slate-900/80 backdrop-blur-xs text-white text-[10px] font-bold tracking-wide">
                                                    {{ ucfirst($comm->sport_category ?? 'Umum') }}
                                                </span>

                                                <span class="absolute top-3 right-3 inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-500 text-white text-[10px] font-bold shadow-xs">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                                                    Open Slot
                                                </span>

                                                <div class="absolute bottom-2.5 left-2.5 right-2.5 flex items-center justify-between text-white text-[11px] font-medium bg-slate-950/65 backdrop-blur-xs px-2.5 py-1.5 rounded-xl border border-white/10">
                                                    <div class="flex items-center gap-1.5 truncate">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-cyan-300 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                        </svg>
                                                        <span class="truncate">{{ $comm->city ?? $comm->location ?? 'Indonesia' }}</span>
                                                    </div>
                                                    <span class="text-[10px] text-white/80 font-bold shrink-0">Bugar.in</span>
                                                </div>
                                            </a>

                                            <!-- Card Content -->
                                            <div class="p-4 space-y-2.5">
                                                <h3 class="font-bold text-slate-900 text-base leading-snug line-clamp-1 group-hover:text-blue-600 transition-colors">
                                                    <a href="{{ route('user.communities.show', $comm->id) }}" class="hover:text-blue-600 transition-colors">
                                                        {{ $comm->name }}
                                                    </a>
                                                </h3>
                                                <p class="text-slate-500 text-xs line-clamp-2 leading-relaxed">
                                                    {{ $comm->description ?? 'Komunitas olahraga aktif yang rutin berkumpul untuk latihan bersama dan membangun kebugaran.' }}
                                                </p>

                                                <!-- Next Session Pill -->
                                                <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px] text-slate-600">
                                                    <div class="flex items-center gap-1.5 truncate">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-blue-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                                        </svg>
                                                        <span class="truncate flex items-center gap-1.5 flex-wrap">
                                                            @if($comm->schedules && $comm->schedules->isNotEmpty())
                                                                @php
                                                                    $firstSch = $comm->schedules->first();
                                                                    $dateFormatted = $firstSch->date ? $firstSch->date->locale('id')->isoFormat('ddd, D MMM Y') : $firstSch->dayLabel();
                                                                    $schDateFull = $firstSch->date ? $firstSch->date->locale('id')->isoFormat('dddd, D MMMM Y') : $firstSch->dayLabel();
                                                                    $schIsJoined = in_array($firstSch->id, $joinedScheduleIds ?? []);
                                                                    $initRegistered = $firstSch->activeParticipantsCount();
                                                                    $initCapacity = $firstSch->capacity;
                                                                    $initRemaining = $firstSch->remainingSlots();
                                                                    $initIsFull = $initCapacity !== null && $initRegistered >= $initCapacity;
                                                                @endphp
                                                                <span>{{ $dateFormatted }} · {{ substr($firstSch->start_time, 0, 5) }} WIB</span>
                                                                @if($firstSch->series_id)
                                                                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[9px] font-bold">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                                                        </svg>
                                                                        <span>Seri</span>
                                                                    </span>
                                                                @endif
                                                                @if($firstSch->streak_enabled)
                                                                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-[9px] font-bold">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                                                                        </svg>
                                                                        <span>Streak</span>
                                                                    </span>
                                                                @endif
                                                            @else
                                                                <span>Jadwal Sesi Mendatang</span>
                                                            @endif
                                                        </span>
                                                    </div>

                                                    @if($comm->schedules && $comm->schedules->isNotEmpty())
                                                        <div class="flex items-center gap-1 shrink-0">
                                                            @if($schIsJoined)
                                                                <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                                    </svg>
                                                                    <span>Terdaftar</span>
                                                                </span>
                                                            @endif
                                                            <button type="button"
                                                                    @click="openExploreScheduleModal({
                                                                        id: {{ $firstSch->id }},
                                                                        title: '{{ addslashes($firstSch->title) }}',
                                                                        dateFull: '{{ $schDateFull }}',
                                                                        time: '{{ substr($firstSch->start_time, 0, 5) }} - {{ substr($firstSch->end_time, 0, 5) }} WIB',
                                                                        location: '{{ addslashes($firstSch->location) }}',
                                                                        mapsUrl: '{{ $firstSch->maps_url }}',
                                                                        description: '{{ addslashes($firstSch->description ?? '') }}',
                                                                        levelLabel: '{{ $firstSch->levelLabel() }}',
                                                                        levelBadgeClass: '{{ $firstSch->levelBadgeClass() }}',
                                                                        streakEnabled: {{ $firstSch->streak_enabled ? 'true' : 'false' }},
                                                                        seriesId: '{{ $firstSch->series_id }}',
                                                                        capacity: {{ $initCapacity !== null ? $initCapacity : 'null' }},
                                                                        registeredCount: {{ $initRegistered }},
                                                                        remaining: {{ $initRemaining !== null ? $initRemaining : 'null' }},
                                                                        isFull: {{ $initIsFull ? 'true' : 'false' }},
                                                                        isJoined: {{ $schIsJoined ? 'true' : 'false' }},
                                                                        availabilityUrl: '{{ route('user.schedules.availability', $firstSch->id) }}',
                                                                        joinUrl: '{{ route('user.schedules.join', $firstSch->id) }}'
                                                                    })"
                                                                    class="px-2 py-0.5 rounded-md bg-blue-50 hover:bg-blue-100 text-blue-700 text-[10px] font-bold transition">
                                                                Detail
                                                            </button>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Card Footer: Members count & Action CTA -->
                                        <div class="p-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 mt-auto">
                                            <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-600">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                </svg>
                                                <span>{{ number_format($comm->members_count ?? $comm->members()->count() ?? 0) }} Member</span>
                                            </div>

                                            <div class="flex items-center gap-2">
                                                @if($isMember)
                                                    <span class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl text-xs font-bold">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                        </svg>
                                                        <span>Tergabung</span>
                                                    </span>
                                                @else
                                                    <form action="{{ route('user.communities.join', $comm->id) }}" method="POST" class="m-0">
                                                        @csrf
                                                        <button type="submit" class="btn-primary text-xs px-3.5 py-1.5">
                                                            Gabung
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>

                                    </div>
                                @endforeach
                            </div>

                            {{-- Empty state saat filter tidak menemukan hasil --}}
                            <div x-show="exploreTotalFiltered === 0" x-cloak class="glass-card rounded-2xl p-10 text-center max-w-md mx-auto space-y-3">
                                <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto border border-blue-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                                    </svg>
                                </div>
                                <h4 class="text-sm font-bold text-slate-900">Komunitas Tidak Ditemukan</h4>
                                <p class="text-xs text-slate-500 leading-relaxed">Coba ubah kata kunci pencarian, kota, atau kategori olahraga.</p>
                                <button type="button" @click="resetExploreFilters()" class="btn-primary text-xs font-bold px-4 py-2 rounded-xl cursor-pointer">
                                    Reset Filter
                                </button>
                            </div>

                            {{-- Alpine Pagination Bar (6 komunitas per halaman, tanpa reload) --}}
                            <div x-show="exploreTotalPages > 1" x-cloak class="glass-card rounded-2xl p-3.5 sm:px-5 sm:py-4 flex flex-col sm:flex-row items-center justify-between gap-3 border border-blue-100/80">
                                <p class="text-xs text-slate-500 font-medium">
                                    Menampilkan <span class="font-bold text-slate-800" x-text="exploreRangeStart + '–' + exploreRangeEnd"></span> dari <span class="font-bold text-slate-800" x-text="exploreTotalFiltered"></span> komunitas
                                </p>

                                <nav class="flex items-center gap-1.5 flex-wrap justify-center" aria-label="Paginasi Komunitas">
                                    <button type="button"
                                            @click="setExplorePage(explorePage - 1)"
                                            :disabled="explorePage <= 1"
                                            :class="explorePage <= 1 ? 'opacity-40 cursor-not-allowed text-slate-400 bg-slate-50' : 'text-slate-700 bg-white hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 cursor-pointer active:scale-95'"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold transition-all">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                                        </svg>
                                        <span class="hidden sm:inline">Sebelumnya</span>
                                    </button>

                                    <template x-for="(p, idx) in explorePageNumbers" :key="'ep-' + idx + '-' + p">
                                        <div>
                                            <template x-if="p === '...'">
                                                <span class="px-2 py-1.5 text-xs font-bold text-slate-400 select-none">...</span>
                                            </template>
                                            <template x-if="p !== '...'">
                                                <button type="button"
                                                        @click="setExplorePage(p)"
                                                        :aria-current="explorePage === p ? 'page' : false"
                                                        :class="explorePage === p
                                                            ? 'bg-gradient-to-r from-blue-600 to-cyan-500 text-white border-transparent shadow-sm shadow-blue-500/25'
                                                            : 'bg-white text-slate-700 border-slate-200 hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200'"
                                                        class="min-w-[34px] h-[34px] px-2.5 rounded-xl border text-xs font-bold transition-all cursor-pointer active:scale-95"
                                                        x-text="p"></button>
                                            </template>
                                        </div>
                                    </template>

                                    <button type="button"
                                            @click="setExplorePage(explorePage + 1)"
                                            :disabled="explorePage >= exploreTotalPages"
                                            :class="explorePage >= exploreTotalPages ? 'opacity-40 cursor-not-allowed text-slate-400 bg-slate-50' : 'text-slate-700 bg-white hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 cursor-pointer active:scale-95'"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold transition-all">
                                        <span class="hidden sm:inline">Berikutnya</span>
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                        </svg>
                                    </button>
                                </nav>
                            </div>
                        @endif
                    </div>

                    <!-- Modal Detail Jadwal di Tab Eksplor -->
                    <div x-show="exploreScheduleModalOpen"
                        x-cloak
                        class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
                        @keydown.escape.window="exploreScheduleModalOpen = false">
                        <template x-if="exploreModalSchedule">
                            <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-slate-100 relative space-y-5"
                                @click.away="exploreScheduleModalOpen = false">

                                <button type="button" @click="exploreScheduleModalOpen = false" class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition" aria-label="Tutup modal">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>

                                <div class="flex items-center gap-2 flex-wrap pr-8">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border"
                                        :class="exploreModalSchedule.levelBadgeClass"
                                        x-text="exploreModalSchedule.levelLabel"></span>

                                    <template x-if="exploreModalSchedule.seriesId">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                            </svg>
                                            <span>Seri Rutin</span>
                                        </span>
                                    </template>

                                    <template x-if="exploreModalSchedule.streakEnabled">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-xs font-bold">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                                            </svg>
                                            <span>Streak Aktif</span>
                                        </span>
                                    </template>
                                </div>

                                <div>
                                    <h3 class="text-xl font-extrabold text-slate-900 leading-snug" x-text="exploreModalSchedule.title"></h3>
                                    <p class="text-xs text-slate-500 mt-1" x-text="exploreModalSchedule.description || 'Latihan bersama rekan komunitas olahraga.'"></p>
                                </div>

                                <div class="p-4 rounded-2xl bg-blue-50/70 border border-blue-100 space-y-3 text-xs">
                                    <div class="flex items-start gap-2.5">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                        </svg>
                                        <div>
                                            <span class="block font-bold text-slate-900" x-text="exploreModalSchedule.dateFull"></span>
                                            <span class="text-slate-500 font-medium" x-text="exploreModalSchedule.time"></span>
                                        </div>
                                    </div>

                                    <div class="flex items-start gap-2.5">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                        <div class="space-y-1">
                                            <span class="block font-bold text-slate-900" x-text="exploreModalSchedule.location"></span>
                                            <template x-if="exploreModalSchedule.mapsUrl">
                                                <a :href="exploreModalSchedule.mapsUrl" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-blue-600 hover:underline font-bold">
                                                    <span>Buka di Google Maps</span>
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                                    </svg>
                                                </a>
                                            </template>
                                        </div>
                                    </div>

                                    <div class="flex items-start gap-2.5">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                        <div>
                                            <span class="block font-bold text-slate-900">Kapasitas Slot</span>
                                            <span class="text-slate-600" x-text="exploreModalSchedule.capacity ? `${exploreModalSchedule.registeredCount || 0}/${exploreModalSchedule.capacity} peserta terdaftar` : `${exploreModalSchedule.registeredCount || 0} peserta terdaftar · Tanpa batas slot`"></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap">
                                    <button type="button" @click="exploreScheduleModalOpen = false" class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 transition">
                                        Tutup
                                    </button>

                                    <div>
                                        <template x-if="exploreModalSchedule.isJoined">
                                            <div class="flex items-center gap-2">
                                                <span class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                    </svg>
                                                    <span>Terdaftar</span>
                                                </span>
                                                <form method="POST" action="{{ route('user.participation.cancel') }}" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan keikutsertaan dalam jadwal ini?')">
                                                    @csrf
                                                    <input type="hidden" name="type" value="schedule">
                                                    <input type="hidden" name="id" :value="exploreModalSchedule.id">
                                                    <button type="submit" class="px-4 py-2.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                                        Batalkan Pendaftaran
                                                    </button>
                                                </form>
                                            </div>
                                        </template>

                                        <template x-if="!exploreModalSchedule.isJoined">
                                            <form method="POST" :action="exploreModalSchedule.joinUrl">
                                                @csrf
                                                <button type="submit"
                                                        :disabled="exploreModalSchedule.isFull"
                                                        :class="exploreModalSchedule.isFull ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'btn-primary'"
                                                        class="px-5 py-2.5 rounded-xl font-bold text-xs transition shadow-xs inline-flex items-center gap-1.5">
                                                    <span x-text="exploreModalSchedule.isFull ? 'Kuota Penuh' : 'Ikuti Sesi Ini'"></span>
                                                    <svg x-show="!exploreModalSchedule.isFull" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                                                    </svg>
                                                </button>
                                            </form>
                                        </template>
                                    </div>
                                </div>

                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================
             4. MODUL 2: EKSPLORASI EVENT
             ============================================================ --}}
        <section x-show="activeSection === 'events'" x-cloak class="space-y-6">
            <div class="glass-card rounded-2xl p-5 sm:p-6 border border-orange-100 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h3 class="text-lg font-bold text-slate-900 tracking-tight">Eksplorasi Event Mendatang</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Turnamen, fun run, gathering olahraga, dan kompetisi yang akan diselenggarakan</p>
                </div>
                <div class="flex flex-wrap items-center gap-3 self-start sm:self-auto w-full sm:w-auto">
                    <label class="sr-only" for="event-search-input">Cari event</label>
                    <input id="event-search-input" type="search" x-model.debounce.200ms="eventSearchQuery"
                           placeholder="Cari nama event..."
                           class="glass-input rounded-xl px-4 py-2 text-sm text-slate-700 w-full sm:w-64">
                    <span class="badge badge--orange shrink-0">
                        {{ $events->count() }} Event Tersedia
                    </span>
                </div>
            </div>

            @if($events->isEmpty())
                <div class="glass-card rounded-2xl p-12 text-center max-w-lg mx-auto">
                    <div class="w-16 h-16 rounded-2xl bg-orange-50 text-orange-500 flex items-center justify-center mx-auto mb-4 border border-orange-100 shadow-xs">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <h4 class="text-lg font-bold text-slate-900 mb-1.5">Belum Ada Event Mendatang</h4>
                    <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto leading-relaxed">
                        Komunitas belum mempublikasikan event olahraga baru saat ini. Seluruh pengumuman kompetisi dan gathering akan otomatis tampil di sini.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach($events as $event)
                        <div class="event-card cursor-pointer transition-transform hover:-translate-y-0.5"
                             x-show="!eventSearchQuery || {{ \Illuminate\Support\Js::from(strtolower($event->title . ' ' . ($event->community?->name ?? '') . ' ' . ($event->location ?? ''))) }}.includes(eventSearchQuery.trim().toLowerCase())"
                             @click="const found = agendaItems.find(i => i.id === 'event-{{ $event->id }}'); if (found) { openScheduleModal(found); }">
                            {{-- Cover area dengan orange gradient --}}
                            <div class="event-card__cover">
                                @if($event->cover_image ?? false)
                                    <img src="{{ \Illuminate\Support\Str::startsWith($event->cover_image, ['http://', 'https://']) ? $event->cover_image : \Illuminate\Support\Facades\Storage::url($event->cover_image) }}"
                                         alt="{{ $event->title }}"
                                         class="w-full h-full object-cover"
                                         onerror="this.style.display='none'">
                                @endif
                                <span class="event-card__type-badge">{{ $event->community?->name ?? 'Event' }}</span>
                            </div>
                            <div class="p-5 flex flex-col flex-1 gap-3">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <span class="badge badge--orange text-[10px]">{{ $event->community?->sport_category ?? 'Event' }}</span>
                                    <span class="text-xs font-bold {{ $event->registration_fee > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                                        {{ $event->registration_fee > 0 ? 'Rp ' . number_format($event->registration_fee, 0, ',', '.') : 'Gratis' }}
                                    </span>
                                </div>
                                <h4 class="text-sm font-bold text-slate-900 leading-snug">{{ $event->title }}</h4>
                                <p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $event->description ?? 'Event olahraga terbuka untuk peserta umum.' }}</p>

                                <div class="mt-3 space-y-1.5 text-xs text-slate-500">
                                    <div class="flex items-center gap-2">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-slate-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        <span>{{ \Carbon\Carbon::parse($event->event_date)->translatedFormat('d F Y') }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-slate-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                        <span class="truncate">{{ $event->location ?? 'Lokasi belum ditentukan' }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-auto pt-3 border-t border-slate-100 flex items-center justify-between" @click.stop>
                                <span class="text-[11px] text-slate-400">Kuota: {{ $event->capacity ?? 'Bebas' }} peserta</span>
                                @php
                                    $morphKey = \App\Models\Event::class . '-' . $event->id;
                                    $eventParticipant = $userParticipants[$morphKey] ?? null;
                                @endphp
                                @if($eventParticipant)
                                    {{-- Tampilkan status saat ini --}}
                                    @php
                                        $statusColor = match($eventParticipant->status) {
                                            'waiting_payment' => 'bg-amber-50 border-amber-200 text-amber-800',
                                            'waiting_list'    => 'bg-blue-50 border-blue-200 text-blue-800',
                                            'registered'      => 'bg-emerald-50 border-emerald-200 text-emerald-800',
                                            'attended'        => 'bg-cyan-50 border-cyan-200 text-cyan-800',
                                            default           => 'bg-slate-50 border-slate-200 text-slate-600',
                                        };
                                    @endphp
                                    <div class="flex flex-col gap-1.5 w-full">
                                        <div class="flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold {{ $statusColor }}">
                                            @if($eventParticipant->status === 'waiting_payment')
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                                </svg>
                                            @elseif($eventParticipant->status === 'waiting_list')
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                </svg>
                                            @elseif(in_array($eventParticipant->status, ['registered', 'attended']))
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                </svg>
                                            @else
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-2.5 h-2.5 shrink-0" viewBox="0 0 8 8" fill="currentColor" aria-hidden="true">
                                                    <circle cx="4" cy="4" r="4"/>
                                                </svg>
                                            @endif
                                            <span>{{ $eventParticipant->statusLabel() }}</span>
                                        </div>
                                        @if($eventParticipant->status === 'waiting_payment')
                                            <p class="text-[10px] text-amber-700 leading-relaxed">
                                                Selesaikan pembayaran <strong>Rp {{ number_format($event->registration_fee, 0, ',', '.') }}</strong> kepada penyelenggara untuk konfirmasi pendaftaran.
                                            </p>
                                            <a href="{{ route('user.payments.show', $eventParticipant) }}" class="inline-flex w-fit items-center rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-[11px] font-bold text-blue-700 transition hover:bg-blue-100">Bayar / Lihat pembayaran</a>
                                        @elseif($eventParticipant->status === 'waiting_list')
                                            <p class="text-[10px] text-blue-600 leading-relaxed">
                                                Menunggu konfirmasi dari penyedia komunitas.
                                            </p>
                                        @endif
                                        {{-- Tombol batalkan --}}
                                        @if(in_array($eventParticipant->status, ['waiting_list', 'waiting_payment', 'registered']))
                                            <form method="POST" action="{{ route('user.participation.cancel') }}">
                                                @csrf
                                                <input type="hidden" name="type" value="event">
                                                <input type="hidden" name="id" value="{{ $event->id }}">
                                                <button type="submit" class="text-[11px] text-slate-400 hover:text-red-500 transition-colors underline">
                                                    Batalkan pendaftaran
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    @if($event->isFull())
                                        <span class="text-[11px] font-bold text-slate-400 px-3 py-1.5 rounded-lg bg-slate-100">Penuh</span>
                                    @else
                                        <form method="POST" action="{{ route('user.events.join', $event) }}">
                                            @csrf
                                            @if($event->registration_fee > 0)
                                                <button type="submit" class="btn-primary text-[11px] py-1.5 px-3 flex items-center gap-1">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                                    </svg>
                                                    <span>Daftar &middot; Rp {{ number_format($event->registration_fee, 0, ',', '.') }}</span>
                                                </button>
                                            @else
                                                <button type="submit" class="btn-primary text-[11px] py-1.5 px-3">Daftar Event (Gratis)</button>
                                            @endif
                                        </form>
                                    @endif
                                @endif
                            </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- ============================================================
             5. MODUL 3: PENGHITUNG BMI (Kemenkes RI & Mobile-Interactive)
             ============================================================ --}}
        <section x-show="activeSection === 'bmi'" x-cloak class="space-y-5 sm:space-y-6" aria-labelledby="bmi-heading">
            <div class="glass-card rounded-2xl p-4 sm:p-6 lg:p-8 border border-blue-100 shadow-xs">

                {{-- Header Card --}}
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 mb-5 sm:mb-7">
                    <div class="max-w-2xl">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge badge--green">Standar Kemenkes RI</span>
                            <span class="badge border"
                                  :class="bmiGender === 'l' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-pink-50 text-pink-700 border-pink-200'"
                                  x-text="'Mode: ' + bmiThresholds.genderLabel"></span>
                        </div>
                        <h3 id="bmi-heading" class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight mt-2.5">
                            Kalkulator Body Mass Index (BMI)
                        </h3>
                        <p class="text-xs sm:text-sm text-slate-500 mt-1 leading-relaxed">
                            Evaluasi indeks massa tubuh (IMT), rentang berat ideal, dan kebutuhan cairan harian yang disesuaikan untuk
                            <strong class="text-slate-700" x-text="bmiThresholds.genderLabel"></strong> menurut acuan Kementerian Kesehatan RI.
                        </p>
                    </div>

                    <button type="button"
                        @click="bmiResetDefault()"
                        class="self-start inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 hover:text-blue-600 transition-colors cursor-pointer active:scale-95">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>

                {{-- Mobile Live Summary Strip (Langsung terlihat di HP tanpa harus scroll ke bawah) --}}
                <div class="lg:hidden mb-5 rounded-2xl border bg-gradient-to-r p-3.5 flex items-center justify-between gap-3 transition-colors"
                     :class="bmiGender === 'l' ? 'border-blue-100 from-blue-50/80 via-white to-blue-50/40' : 'border-pink-100 from-pink-50/80 via-white to-pink-50/40'">
                    <div class="min-w-0">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Skor IMT Saat Ini</span>
                        <div class="flex items-baseline gap-1.5 mt-0.5">
                            <span class="text-2xl font-extrabold text-slate-900 tabular-nums" x-text="bmiValue"></span>
                            <span class="text-[11px] font-medium text-slate-500">kg/m²</span>
                        </div>
                    </div>
                    <div class="text-right flex flex-col items-end gap-1">
                        <span :class="[bmiCategory.bg, bmiCategory.color, bmiCategory.border]"
                            class="inline-block px-2.5 py-1 rounded-full text-[11px] font-bold border leading-tight"
                            x-text="bmiCategory.label">
                        </span>
                        <span class="text-[10px] text-slate-500 font-medium" x-text="'Ideal: ' + idealWeightRange"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-7 items-start">

                    {{-- ========================================================
                         KOLOM KIRI: FORM INPUT INTERAKTIF & BATAS VALIDASI
                         ======================================================== --}}
                    <div class="lg:col-span-7 space-y-4 sm:space-y-5">

                        {{-- 1. Selector Jenis Kelamin (Tulisan saja, tema Biru & Pink) --}}
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="block text-xs font-bold text-slate-700">Jenis Kelamin</label>
                                <span class="text-[11px] text-slate-400 font-medium">Batas IMT &amp; ideal berbeda</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2.5" role="group" aria-label="Pilih Jenis Kelamin">
                                <button type="button"
                                    @click="bmiGender = 'l'"
                                    :aria-pressed="bmiGender === 'l'"
                                    :class="bmiGender === 'l'
                                        ? 'bg-blue-50 text-blue-700 border-blue-400 ring-2 ring-blue-100 shadow-sm'
                                        : 'bg-white text-slate-600 border-slate-200 hover:border-blue-200 hover:text-blue-700'"
                                    class="min-h-[52px] px-3 py-2.5 rounded-xl border transition-all cursor-pointer flex flex-col items-center justify-center text-center active:scale-[0.98]">
                                    <span class="block text-xs sm:text-sm font-bold leading-tight">Laki-laki</span>
                                    <span class="block text-[10px] opacity-80 mt-0.5 leading-tight">Ideal 18.0–25.0</span>
                                </button>

                                <button type="button"
                                    @click="bmiGender = 'p'"
                                    :aria-pressed="bmiGender === 'p'"
                                    :class="bmiGender === 'p'
                                        ? 'bg-pink-50 text-pink-700 border-pink-400 ring-2 ring-pink-100 shadow-sm'
                                        : 'bg-white text-slate-600 border-slate-200 hover:border-pink-200 hover:text-pink-700'"
                                    class="min-h-[52px] px-3 py-2.5 rounded-xl border transition-all cursor-pointer flex flex-col items-center justify-center text-center active:scale-[0.98]">
                                    <span class="block text-xs sm:text-sm font-bold leading-tight">Perempuan</span>
                                    <span class="block text-[10px] opacity-80 mt-0.5 leading-tight">Ideal 17.0–23.0</span>
                                </button>
                            </div>
                        </div>

                        {{-- 2. Tinggi Badan (cm) & Berat Badan (kg) --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                            {{-- Tinggi Badan --}}
                            <div class="rounded-2xl border bg-slate-50/60 p-3.5 sm:p-4 space-y-3 transition-colors"
                                 :class="bmiErrors.height ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200/80'">
                                <div class="flex items-center justify-between gap-2">
                                    <label for="bmi-height-input" class="text-xs font-bold text-slate-700">Tinggi Badan</label>
                                    <span class="text-[11px] font-medium text-slate-400">50–250 cm</span>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                        @click="bmiStep('bmiHeight', -1, 50, 250, 0)"
                                        :disabled="Number(bmiHeight) <= 50"
                                        aria-label="Kurangi tinggi badan 1 cm"
                                        class="w-11 h-11 min-w-[44px] rounded-xl border border-slate-200 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-bold text-base flex items-center justify-center transition-colors cursor-pointer active:scale-95">
                                        &minus;
                                    </button>
                                    <div class="relative flex-1">
                                        <input id="bmi-height-input"
                                            type="number"
                                            inputmode="decimal"
                                            min="50"
                                            max="250"
                                            step="1"
                                            :value="bmiHeight"
                                            @keydown="bmiBlockInvalidKeys($event, true)"
                                            @input="bmiSanitizeField('bmiHeight', $event, true)"
                                            aria-label="Tinggi badan dalam sentimeter"
                                            class="bmi-number-input glass-input w-full h-11 pl-3 pr-9 text-center text-sm sm:text-base font-extrabold text-slate-900 tabular-nums"
                                            :class="bmiErrors.height ? 'border-rose-400 focus:border-rose-500' : ''">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-400 pointer-events-none">cm</span>
                                    </div>
                                    <button type="button"
                                        @click="bmiStep('bmiHeight', 1, 50, 250, 0)"
                                        :disabled="Number(bmiHeight) >= 250"
                                        aria-label="Tambah tinggi badan 1 cm"
                                        class="w-11 h-11 min-w-[44px] rounded-xl border border-slate-200 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-bold text-base flex items-center justify-center transition-colors cursor-pointer active:scale-95">
                                        +
                                    </button>
                                </div>

                                <div>
                                    <input type="range"
                                        min="50"
                                        max="250"
                                        step="1"
                                        x-model.number="bmiHeight"
                                        aria-label="Slider tinggi badan"
                                        class="bmi-range"
                                        :class="bmiGender === 'p' ? 'bmi-range--female' : ''">
                                    <div class="flex justify-between text-[10px] text-slate-400 font-medium mt-1">
                                        <span>50 cm</span>
                                        <span>150 cm</span>
                                        <span>250 cm</span>
                                    </div>
                                </div>

                                <p x-show="bmiErrors.height" x-cloak class="text-[11px] font-semibold text-rose-600 flex items-center gap-1">
                                    <span>!</span>
                                    <span x-text="bmiErrors.height"></span>
                                </p>
                            </div>

                            {{-- Berat Badan --}}
                            <div class="rounded-2xl border bg-slate-50/60 p-3.5 sm:p-4 space-y-3 transition-colors"
                                 :class="bmiErrors.weight ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200/80'">
                                <div class="flex items-center justify-between gap-2">
                                    <label for="bmi-weight-input" class="text-xs font-bold text-slate-700">Berat Badan</label>
                                    <span class="text-[11px] font-medium text-slate-400">10–300 kg</span>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                        @click="bmiStep('bmiWeight', -0.5, 10, 300, 1)"
                                        :disabled="Number(bmiWeight) <= 10"
                                        aria-label="Kurangi berat badan 0.5 kg"
                                        class="w-11 h-11 min-w-[44px] rounded-xl border border-slate-200 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-bold text-base flex items-center justify-center transition-colors cursor-pointer active:scale-95">
                                        &minus;
                                    </button>
                                    <div class="relative flex-1">
                                        <input id="bmi-weight-input"
                                            type="number"
                                            inputmode="decimal"
                                            min="10"
                                            max="300"
                                            step="0.5"
                                            :value="bmiWeight"
                                            @keydown="bmiBlockInvalidKeys($event, true)"
                                            @input="bmiSanitizeField('bmiWeight', $event, true)"
                                            aria-label="Berat badan dalam kilogram"
                                            class="bmi-number-input glass-input w-full h-11 pl-3 pr-9 text-center text-sm sm:text-base font-extrabold text-slate-900 tabular-nums"
                                            :class="bmiErrors.weight ? 'border-rose-400 focus:border-rose-500' : ''">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-400 pointer-events-none">kg</span>
                                    </div>
                                    <button type="button"
                                        @click="bmiStep('bmiWeight', 0.5, 10, 300, 1)"
                                        :disabled="Number(bmiWeight) >= 300"
                                        aria-label="Tambah berat badan 0.5 kg"
                                        class="w-11 h-11 min-w-[44px] rounded-xl border border-slate-200 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-bold text-base flex items-center justify-center transition-colors cursor-pointer active:scale-95">
                                        +
                                    </button>
                                </div>

                                <div>
                                    <input type="range"
                                        min="10"
                                        max="300"
                                        step="0.5"
                                        x-model.number="bmiWeight"
                                        aria-label="Slider berat badan"
                                        class="bmi-range"
                                        :class="bmiGender === 'p' ? 'bmi-range--female' : ''">
                                    <div class="flex justify-between text-[10px] text-slate-400 font-medium mt-1">
                                        <span>10 kg</span>
                                        <span>150 kg</span>
                                        <span>300 kg</span>
                                    </div>
                                </div>

                                <p x-show="bmiErrors.weight" x-cloak class="text-[11px] font-semibold text-rose-600 flex items-center gap-1">
                                    <span>!</span>
                                    <span x-text="bmiErrors.weight"></span>
                                </p>
                            </div>
                        </div>

                        {{-- 3. Usia (Tahun) --}}
                        <div class="rounded-2xl border bg-slate-50/60 p-3.5 sm:p-4 space-y-2.5 transition-colors"
                             :class="bmiErrors.age ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200/80'">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                                <div>
                                    <label for="bmi-age-input" class="text-xs font-bold text-slate-700">Usia (Tahun)</label>
                                    <p class="text-[11px] text-slate-400">Digunakan untuk kebutuhan cairan AKG &amp; catatan usia (10–100 thn)</p>
                                </div>

                                <div class="flex items-center gap-1.5 sm:w-48">
                                    <button type="button"
                                        @click="bmiStep('bmiAge', -1, 10, 100, 0)"
                                        :disabled="Number(bmiAge) <= 10"
                                        aria-label="Kurangi usia 1 tahun"
                                        class="w-11 h-11 min-w-[44px] rounded-xl border border-slate-200 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-bold text-base flex items-center justify-center transition-colors cursor-pointer active:scale-95">
                                        &minus;
                                    </button>
                                    <div class="relative flex-1">
                                        <input id="bmi-age-input"
                                            type="number"
                                            inputmode="numeric"
                                            min="10"
                                            max="100"
                                            step="1"
                                            :value="bmiAge"
                                            @keydown="bmiBlockInvalidKeys($event, false)"
                                            @input="bmiSanitizeField('bmiAge', $event, false)"
                                            aria-label="Usia dalam tahun"
                                            class="bmi-number-input glass-input w-full h-11 pl-3 pr-9 text-center text-sm sm:text-base font-extrabold text-slate-900 tabular-nums"
                                            :class="bmiErrors.age ? 'border-rose-400 focus:border-rose-500' : ''">
                                        <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none">thn</span>
                                    </div>
                                    <button type="button"
                                        @click="bmiStep('bmiAge', 1, 10, 100, 0)"
                                        :disabled="Number(bmiAge) >= 100"
                                        aria-label="Tambah usia 1 tahun"
                                        class="w-11 h-11 min-w-[44px] rounded-xl border border-slate-200 bg-white hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed text-slate-700 font-bold text-base flex items-center justify-center transition-colors cursor-pointer active:scale-95">
                                        +
                                    </button>
                                </div>
                            </div>

                            <p x-show="bmiErrors.age" x-cloak class="text-[11px] font-semibold text-rose-600 flex items-center gap-1">
                                <span>!</span>
                                <span x-text="bmiErrors.age"></span>
                            </p>

                            <p x-show="bmiIsUnder18" x-cloak class="text-[11px] font-medium text-amber-700 bg-amber-50 border border-amber-200/80 rounded-xl px-3 py-2">
                                Catatan: Klasifikasi IMT dewasa Kemenkes ditujukan untuk usia &ge; 18 tahun. Untuk usia di bawah 18 tahun, penilaian gizi menggunakan kurva IMT menurut umur (IMT/U).
                            </p>
                        </div>

                        {{-- 4. Kartu Referensi Kategori Kemenkes RI (Berubah Dinamis Sesuai Gender & Menyala Saat Aktif) --}}
                        <div class="p-3.5 sm:p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-xs font-bold text-slate-800">
                                    Kategori Standar Kemenkes RI &mdash;
                                    <span :class="bmiGender === 'l' ? 'text-blue-600' : 'text-pink-600'" x-text="bmiThresholds.genderLabel"></span>
                                </div>
                                <span class="text-[10px] font-medium text-slate-400">Otomatis mengikuti gender</span>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                                <div class="p-2.5 rounded-xl border transition-all"
                                     :class="bmiCategory.key === 'kurus' ? 'bg-amber-50 border-amber-400 ring-2 ring-amber-100 text-amber-900 font-bold' : 'bg-white border-slate-200/80 text-slate-600'">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold" x-text="bmiThresholds.underText"></span>
                                        <span x-show="bmiCategory.key === 'kurus'" class="w-2 h-2 rounded-full bg-amber-500"></span>
                                    </div>
                                    <div class="mt-0.5 text-[10px] opacity-85">Kurus</div>
                                </div>

                                <div class="p-2.5 rounded-xl border transition-all"
                                     :class="bmiCategory.key === 'normal' ? 'bg-emerald-50 border-emerald-400 ring-2 ring-emerald-100 text-emerald-900 font-bold' : 'bg-white border-emerald-200/70 text-emerald-800'">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold" x-text="bmiThresholds.normalText"></span>
                                        <span x-show="bmiCategory.key === 'normal'" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    </div>
                                    <div class="mt-0.5 text-[10px] opacity-85">Normal (Ideal)</div>
                                </div>

                                <div class="p-2.5 rounded-xl border transition-all"
                                     :class="bmiCategory.key === 'gemuk' ? 'bg-orange-50 border-orange-400 ring-2 ring-orange-100 text-orange-900 font-bold' : 'bg-white border-slate-200/80 text-slate-600'">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold" x-text="bmiThresholds.overText"></span>
                                        <span x-show="bmiCategory.key === 'gemuk'" class="w-2 h-2 rounded-full bg-orange-500"></span>
                                    </div>
                                    <div class="mt-0.5 text-[10px] opacity-85">Gemuk</div>
                                </div>

                                <div class="p-2.5 rounded-xl border transition-all"
                                     :class="bmiCategory.key === 'obesitas' ? 'bg-red-50 border-red-400 ring-2 ring-red-100 text-red-900 font-bold' : 'bg-white border-slate-200/80 text-slate-600'">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold" x-text="bmiThresholds.obeseText"></span>
                                        <span x-show="bmiCategory.key === 'obesitas'" class="w-2 h-2 rounded-full bg-red-500"></span>
                                    </div>
                                    <div class="mt-0.5 text-[10px] opacity-85">Obesitas</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- ========================================================
                         KOLOM KANAN: PANEL HASIL INTERAKTIF & GAUGE
                         ======================================================== --}}
                    <div class="lg:col-span-5">
                        <div class="rounded-2xl p-4 sm:p-6 bg-gradient-to-br border shadow-xs space-y-5 transition-colors"
                             :class="bmiGender === 'l' ? 'from-white via-blue-50/35 to-sky-50/25 border-blue-100' : 'from-white via-pink-50/35 to-rose-50/20 border-pink-100'">

                            {{-- Score + Badge --}}
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Hasil Skrining IMT</span>
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                          :class="bmiGender === 'l' ? 'bg-blue-100 text-blue-700' : 'bg-pink-100 text-pink-700'"
                                          x-text="bmiThresholds.genderLabel"></span>
                                </div>

                                <div class="flex flex-wrap items-baseline justify-between gap-3 mt-2.5">
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-4xl sm:text-5xl font-extrabold text-slate-900 tracking-tight tabular-nums" x-text="bmiValue"></span>
                                        <span class="text-xs font-semibold text-slate-500">kg/m&sup2;</span>
                                    </div>

                                    <span :class="[bmiCategory.bg, bmiCategory.color, bmiCategory.border]"
                                        class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border"
                                        x-text="bmiCategory.label">
                                    </span>
                                </div>
                            </div>

                            {{-- Interactive Visual Gauge Bar (Segmen Berubah Saat Ganti Gender) --}}
                            <div class="space-y-1.5">
                                <div class="relative pt-3 pb-1">
                                    {{-- Indicator Pin --}}
                                    <div x-show="bmiIsValid"
                                         x-cloak
                                         class="absolute top-0 -translate-x-1/2 transition-all duration-300 ease-out z-10 flex flex-col items-center pointer-events-none"
                                         :style="'left: ' + bmiGaugePercent + '%'">
                                        <span class="w-3 h-3 rounded-full bg-slate-900 border-2 border-white shadow-sm"></span>
                                        <span class="w-0.5 h-3 bg-slate-900/80"></span>
                                    </div>

                                    {{-- 4 Colored Segments --}}
                                    <div class="h-3 w-full rounded-full overflow-hidden flex bg-slate-100 shadow-inner">
                                        <div class="h-full bg-amber-400 transition-all duration-300" :style="'width: ' + bmiGaugeSegments.kurus + '%'" title="Kurus"></div>
                                        <div class="h-full bg-emerald-500 transition-all duration-300" :style="'width: ' + bmiGaugeSegments.normal + '%'" title="Normal"></div>
                                        <div class="h-full bg-orange-400 transition-all duration-300" :style="'width: ' + bmiGaugeSegments.gemuk + '%'" title="Gemuk"></div>
                                        <div class="h-full bg-red-500 transition-all duration-300" :style="'width: ' + bmiGaugeSegments.obesitas + '%'" title="Obesitas"></div>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between text-[10px] font-semibold text-slate-400 tabular-nums">
                                    <span>12</span>
                                    <span class="text-amber-700" x-text="bmiThresholds.underMax.toFixed(1)"></span>
                                    <span class="text-emerald-700 font-bold" x-text="bmiThresholds.normalMax.toFixed(1)"></span>
                                    <span class="text-orange-700" x-text="bmiThresholds.overMax.toFixed(1)"></span>
                                    <span>36+</span>
                                </div>
                            </div>

                            {{-- Selisih ke Berat Ideal --}}
                            <div x-show="bmiWeightDelta" x-cloak
                                 class="rounded-xl px-3.5 py-2.5 text-xs font-semibold border"
                                 :class="{
                                     'bg-emerald-50 border-emerald-200 text-emerald-800': bmiWeightDelta && bmiWeightDelta.tone === 'emerald',
                                     'bg-amber-50 border-amber-200 text-amber-800': bmiWeightDelta && bmiWeightDelta.tone === 'amber',
                                     'bg-orange-50 border-orange-200 text-orange-800': bmiWeightDelta && bmiWeightDelta.tone === 'orange'
                                 }"
                                 x-text="bmiWeightDelta ? bmiWeightDelta.text : ''">
                            </div>

                            {{-- Ringkasan Metrik Spesifik Gender Kemenkes --}}
                            <div class="pt-4 border-t border-slate-200/70 space-y-2.5 text-xs">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Rentang Berat Ideal (IMT):</span>
                                    <span class="font-bold text-slate-900 tabular-nums text-right" x-text="idealWeightRange"></span>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">
                                        Target Ideal Broca <span class="text-[10px] text-slate-400" x-text="'(' + bmiThresholds.brocaFormulaText + ')'"></span>:
                                    </span>
                                    <span class="font-bold text-slate-900 tabular-nums text-right" x-text="brocaIdealWeight"></span>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Batas Lingkar Perut Sehat:</span>
                                    <span class="font-bold text-slate-900 tabular-nums text-right" x-text="bmiThresholds.waistLimit"></span>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Kebutuhan Air Harian (AKG):</span>
                                    <span class="font-bold text-slate-900 text-right" x-text="bmiWaterRecommendation"></span>
                                </div>
                            </div>

                            {{-- Interactive Save Action --}}
                            <div class="pt-1">
                                <button type="button"
                                    @click="saveBmiHistory()"
                                    :disabled="!bmiIsValid"
                                    class="w-full min-h-[44px] px-4 py-2.5 rounded-xl text-xs font-bold transition-all cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed flex items-center justify-center gap-1.5 active:scale-[0.98]"
                                    :class="bmiSavedFlash
                                        ? 'bg-emerald-600 text-white shadow-xs'
                                        : (bmiGender === 'l' ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-xs' : 'bg-pink-600 hover:bg-pink-700 text-white shadow-xs')">
                                    <span x-show="bmiSavedFlash" class="inline-flex items-center gap-1.5">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        <span>Tersimpan di Tabel Riwayat</span>
                                    </span>
                                    <span x-show="!bmiSavedFlash">Simpan Hasil Cek</span>
                                </button>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            {{-- ========================================================
                 TABEL BESAR FULL-WIDTH: RIWAYAT HASIL CEK BMI
                 ======================================================== --}}
            <div class="glass-card rounded-2xl p-4 sm:p-6 border border-slate-200/80 shadow-xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h4 class="text-sm sm:text-base font-bold text-slate-900">Riwayat Hasil Cek BMI</h4>
                        <span class="badge badge--blue" x-text="bmiHistory.length + ' tersimpan'"></span>
                    </div>

                    <button type="button"
                        x-show="bmiHistory.length > 0"
                        x-cloak
                        @click="clearBmiHistory()"
                        class="text-xs font-semibold text-rose-600 hover:text-rose-700 px-3 py-1.5 rounded-xl border border-rose-200/80 bg-rose-50/50 hover:bg-rose-50 transition-colors cursor-pointer">
                        Hapus Semua
                    </button>
                </div>

                {{-- Empty State --}}
                <div x-show="bmiHistory.length === 0"
                     class="rounded-xl border border-dashed border-slate-200 bg-slate-50/60 py-8 px-4 text-center">
                    <p class="text-xs sm:text-sm font-medium text-slate-500">
                        Belum ada riwayat cek tersimpan. Tekan tombol <strong class="text-slate-700">Simpan Hasil Cek</strong> di atas untuk mencatat riwayat perhitungan BMI Anda.
                    </p>
                </div>

                {{-- Desktop & Tablet Full Table --}}
                <div x-show="bmiHistory.length > 0" x-cloak class="hidden sm:block overflow-x-auto rounded-xl border border-slate-200/80">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-4">Waktu Cek</th>
                                <th class="py-3 px-4">Jenis Kelamin</th>
                                <th class="py-3 px-4">Data Tubuh (TB / BB / Usia)</th>
                                <th class="py-3 px-4">Skor IMT</th>
                                <th class="py-3 px-4">Kategori Kemenkes</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs bg-white">
                            <template x-for="item in bmiHistory" :key="item.id">
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="py-3 px-4 text-slate-500 whitespace-nowrap" x-text="item.date"></td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                              :class="item.gender === 'p' ? 'bg-pink-50 text-pink-700 border-pink-200' : 'bg-blue-50 text-blue-700 border-blue-200'"
                                              x-text="item.genderLabel">
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-slate-700 font-medium tabular-nums whitespace-nowrap"
                                        x-text="item.height + ' cm  •  ' + item.weight + ' kg  •  ' + item.age + ' thn'"></td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <span class="text-sm font-extrabold text-slate-900 tabular-nums" x-text="item.bmi"></span>
                                        <span class="text-[11px] text-slate-400">kg/m&sup2;</span>
                                    </td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                              :class="{
                                                  'bg-amber-50 text-amber-700 border-amber-200': item.categoryKey === 'kurus',
                                                  'bg-emerald-50 text-emerald-700 border-emerald-200': item.categoryKey === 'normal',
                                                  'bg-orange-50 text-orange-700 border-orange-200': item.categoryKey === 'gemuk',
                                                  'bg-red-50 text-red-700 border-red-200': item.categoryKey === 'obesitas'
                                              }"
                                              x-text="item.category">
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button"
                                                @click="loadBmiHistory(item)"
                                                class="px-2.5 py-1.5 rounded-lg border border-blue-200 bg-blue-50/70 hover:bg-blue-100 text-blue-700 text-[11px] font-bold transition-colors cursor-pointer">
                                                Muat
                                            </button>
                                            <button type="button"
                                                @click="removeBmiHistory(item.id)"
                                                class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 text-rose-600 text-[11px] font-bold transition-colors cursor-pointer">
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Full-Width Cards --}}
                <div x-show="bmiHistory.length > 0" x-cloak class="sm:hidden space-y-2.5">
                    <template x-for="item in bmiHistory" :key="item.id">
                        <div class="rounded-xl border border-slate-200/80 bg-white p-3.5 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-base font-extrabold text-slate-900 tabular-nums" x-text="item.bmi"></span>
                                        <span class="text-[11px] text-slate-400">kg/m&sup2;</span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                              :class="item.gender === 'p' ? 'bg-pink-50 text-pink-700 border-pink-200' : 'bg-blue-50 text-blue-700 border-blue-200'"
                                              x-text="item.genderLabel"></span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-0.5 tabular-nums"
                                       x-text="item.height + ' cm • ' + item.weight + ' kg • ' + item.age + ' thn'"></p>
                                </div>

                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border flex-shrink-0"
                                      :class="{
                                          'bg-amber-50 text-amber-700 border-amber-200': item.categoryKey === 'kurus',
                                          'bg-emerald-50 text-emerald-700 border-emerald-200': item.categoryKey === 'normal',
                                          'bg-orange-50 text-orange-700 border-orange-200': item.categoryKey === 'gemuk',
                                          'bg-red-50 text-red-700 border-red-200': item.categoryKey === 'obesitas'
                                      }"
                                      x-text="item.category.split(' ')[0]">
                                </span>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                                <span class="text-[10px] text-slate-400" x-text="item.date"></span>
                                <div class="flex items-center gap-2">
                                    <button type="button"
                                        @click="loadBmiHistory(item)"
                                        class="min-h-[36px] px-3 py-1 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 text-[11px] font-bold cursor-pointer">
                                        Muat
                                    </button>
                                    <button type="button"
                                        @click="removeBmiHistory(item.id)"
                                        class="min-h-[36px] px-3 py-1 rounded-lg border border-rose-200 bg-white text-rose-600 text-[11px] font-bold cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        {{-- ============================================================
             6. MODUL 4: STREAK & POIN USER
             ============================================================ --}}
        <section x-show="activeSection === 'streak'" x-cloak class="space-y-6">
            @php
                $currentStreakWeeks = (int) ($streakStats['current'] ?? 0);
                $longestStreakWeeks = (int) ($streakStats['longest'] ?? 0);
                $isFlameActive = $currentStreakWeeks > 0;
                $thisWeekDone = !empty($streakStats['this_week_done']);
            @endphp

            {{-- B. Editorial Hero Section: Streak & Poin Olahraga + Flame SVG Showcase --}}
            <div class="relative overflow-hidden rounded-3xl border {{ $isFlameActive ? 'border-orange-200/80 bg-gradient-to-br from-white via-[#FFFDF9] to-blue-50/70' : 'border-blue-100 bg-gradient-to-br from-white via-[#F8FAFF] to-cyan-50/70' }} p-5 sm:p-8 shadow-sm">
                <div class="pointer-events-none absolute -right-12 -top-16 h-60 w-60 rounded-full {{ $isFlameActive ? 'bg-orange-400/12' : 'bg-cyan-400/10' }} blur-3xl" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -bottom-16 left-1/3 h-48 w-48 rounded-full bg-blue-500/8 blur-3xl" aria-hidden="true"></div>

                <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-center">
                    {{-- Kiri: Narasi Personal, Panduan Check-in, & Ringkasan Rekor --}}
                    <div class="lg:col-span-7 flex flex-col justify-between gap-5">
                        <div>
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-cyan-50 border border-cyan-200/80 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-cyan-800">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z"/>
                                    </svg>
                                    Program Konsistensi Olahraga
                                </span>
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/90 border border-blue-100 px-3 py-1 text-[11px] font-semibold text-slate-600">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $user->email_verified_at ? 'bg-[#10B981]' : 'bg-blue-500' }}"></span>
                                    {{ $user->email_verified_at ? 'Akun Member' : 'Akun Aktif' }}
                                </span>
                            </div>

                            <h3 class="mt-3.5 text-2xl sm:text-4xl font-extrabold tracking-tight text-slate-900 leading-tight">
                                Streak &amp; Poin Olahraga
                            </h3>
                            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">
                                Setiap sesi yang kamu hadiri bersama komunitas membentuk ritme kebugaran jangka panjang. Scan QR lewat penyedia saat hadir untuk mencatat streak mingguan dan menambah Gerak Poin.
                            </p>
                        </div>

                        {{-- 3 Meta Strip Informatif: Rekor Streak, Status Pekan Ini, Total Sesi --}}
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="rounded-2xl border border-blue-100/90 bg-white/90 px-4 py-3 shadow-2xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Rekor Streak</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0"/>
                                    </svg>
                                </div>
                                <p class="mt-1 text-lg font-extrabold text-slate-900 tabular-nums">
                                    {{ number_format($longestStreakWeeks, 0, ',', '.') }}
                                    <span class="text-xs font-semibold text-slate-500">minggu</span>
                                </p>
                            </div>

                            <div class="rounded-2xl border {{ $thisWeekDone ? 'border-emerald-200/80 bg-emerald-50/60' : 'border-orange-200/80 bg-orange-50/50' }} px-4 py-3 shadow-2xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider {{ $thisWeekDone ? 'text-emerald-700' : 'text-orange-700' }}">Pekan Berjalan</span>
                                    @if($thisWeekDone)
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-[#10B981] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    @else
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-[#F97316] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    @endif
                                </div>
                                <p class="mt-1 text-sm font-extrabold {{ $thisWeekDone ? 'text-emerald-800' : 'text-orange-800' }}">
                                    {{ $thisWeekDone ? 'Target Tercapai' : 'Menunggu Sesi' }}
                                </p>
                            </div>

                            <div class="rounded-2xl border border-blue-100/90 bg-white/90 px-4 py-3 shadow-2xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Kehadiran</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-cyan-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                                    </svg>
                                </div>
                                <p class="mt-1 text-lg font-extrabold text-slate-900 tabular-nums">
                                    {{ number_format($streakStats['sessions'] ?? 0, 0, ',', '.') }}
                                    <span class="text-xs font-semibold text-slate-500">sesi</span>
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- Kanan: Flame Showcase Card --}}
                    <div class="lg:col-span-5">
                        <div class="relative flex flex-col items-center justify-center rounded-2xl border {{ $isFlameActive ? 'border-orange-200/90 bg-gradient-to-b from-[#FFFBF4] via-white to-orange-50/75' : 'border-slate-200/80 bg-white/85' }} p-6 text-center shadow-xs">
                            <div class="relative flex items-center justify-center w-24 h-24 rounded-full {{ $isFlameActive ? 'bg-gradient-to-b from-amber-100 via-orange-100/80 to-orange-50 ring-4 ring-orange-200/70 shadow-md shadow-orange-200/40' : 'bg-slate-100 ring-4 ring-slate-200/70' }}">
                                <svg xmlns="http://www.w3.org/2000/svg"
                                     class="w-14 h-14 {{ $isFlameActive ? 'streak-flame-breathe drop-shadow-[0_4px_10px_rgba(249,115,22,0.38)]' : 'opacity-65' }}"
                                     viewBox="0 0 24 24"
                                     aria-hidden="true">
                                    <defs>
                                        <linearGradient id="streakFlameGrad" x1="50%" y1="0%" x2="50%" y2="100%">
                                            @if($isFlameActive)
                                                <stop offset="0%" stop-color="#FDE047"/>
                                                <stop offset="48%" stop-color="#FB923C"/>
                                                <stop offset="100%" stop-color="#EA580C"/>
                                            @else
                                                <stop offset="0%" stop-color="#CBD5E1"/>
                                                <stop offset="100%" stop-color="#94A3B8"/>
                                            @endif
                                        </linearGradient>
                                    </defs>
                                    <path fill="url(#streakFlameGrad)" d="M17.66 11.2c-.23-.3-.51-.56-.77-.82c-.67-.6-1.43-1.03-2.07-1.66C13.33 7.26 13 4.85 13.95 3c-.95.23-1.78.75-2.49 1.32c-2.59 2.08-3.61 5.75-2.39 8.9c.04.1.08.2.08.33c0 .22-.15.42-.35.5c-.23.1-.47.04-.66-.12a.6.6 0 0 1-.14-.17c-1.13-1.43-1.31-3.48-.55-5.12C5.78 10 4.87 12.3 5 14.47c.06.5.12 1 .29 1.5c.14.6.41 1.2.71 1.73c1.08 1.73 2.95 2.97 4.96 3.22c2.14.27 4.43-.12 6.07-1.6c1.83-1.66 2.47-4.32 1.53-6.6l-.13-.26c-.21-.46-.77-1.26-.77-1.26m-3.16 6.3c-.28.24-.74.5-1.1.6c-1.12.4-2.24-.16-2.9-.82c1.19-.28 1.9-1.16 2.11-2.05c.17-.8-.15-1.46-.28-2.23c-.12-.74-.1-1.37.17-2.06c.19.38.39.76.63 1.06c.77 1 1.98 1.44 2.24 2.8c.04.14.06.28.06.43c.03.82-.33 1.72-.93 2.27"/>
                                </svg>
                            </div>

                            <div class="mt-3.5 flex items-baseline justify-center gap-2">
                                <span class="text-4xl sm:text-5xl font-black tracking-tight tabular-nums leading-none {{ $isFlameActive ? 'bg-gradient-to-r from-amber-500 via-orange-500 to-orange-600 bg-clip-text text-transparent' : 'text-slate-400' }}">
                                    {{ number_format($currentStreakWeeks, 0, ',', '.') }}
                                </span>
                                <span class="text-xs sm:text-sm font-extrabold uppercase tracking-[0.2em] {{ $isFlameActive ? 'text-orange-600' : 'text-slate-400' }}">
                                    weeks
                                </span>
                            </div>

                            <div class="mt-3 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold border {{ $isFlameActive && $thisWeekDone ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : ($isFlameActive ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-blue-50 border-blue-100 text-blue-700') }}">
                                @if($isFlameActive && $thisWeekDone)
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-[#10B981]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    <span>Streak menyala — pekan ini aman</span>
                                @elseif($isFlameActive)
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span>Hadiri 1 sesi pekan ini agar tetap menyala</span>
                                @else
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>Mulai streak dengan 1 sesi valid pekan ini</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- C. Gerak Poin & Progres Level Pengguna (Pasangan Visual Terhubung) --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                <div class="lg:col-span-5 glass-card rounded-2xl border border-cyan-200/80 bg-gradient-to-br from-white via-[#F8FAFF] to-cyan-50/60 p-5 sm:p-6 flex flex-col justify-between gap-4 shadow-xs">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-cyan-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                                Gerak Poin
                            </span>
                            <div class="mt-2.5 flex items-baseline gap-1.5">
                                <span class="text-3xl sm:text-4xl font-extrabold tracking-tight text-blue-700 tabular-nums">
                                    {{ number_format($pointsStats['balance'], 0, ',', '.') }}
                                </span>
                                <span class="text-sm font-extrabold uppercase tracking-wide text-cyan-600">PTS</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Poin akumulatif penentu level aktivitasmu</p>
                        </div>
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-600 to-cyan-500 text-white flex items-center justify-center shrink-0 shadow-sm shadow-blue-200/70" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                        </div>
                    </div>

                    <div class="pt-3.5 border-t border-blue-100/80 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="inline-flex items-center gap-2 font-semibold text-slate-700">
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-[#84CC16]/15 text-[#65A30D] shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941"/>
                                </svg>
                            </span>
                            <span>+{{ number_format($pointsStats['earned_this_month'], 0, ',', '.') }} PTS bulan ini</span>
                        </div>
                        <span class="text-[11px] font-medium text-slate-400">Otomatis dari check-in</span>
                    </div>
                </div>

                {{-- Kartu Level Pengguna (UI-RF-07b) --}}
                <div class="lg:col-span-7 flex [&>*]:w-full">
                    <x-user.level-badge :progress="$levelProgress ?? []" size="full" />
                </div>
            </div>

            {{-- D. Ritme Olahraga Pekan Ini --}}
            <div class="glass-card rounded-2xl border border-blue-100 bg-white p-5 sm:p-6 shadow-xs">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="text-lg font-extrabold text-slate-900">Ritme Olahraga Pekan Ini</h4>
                            <span class="rounded-full bg-blue-50 border border-blue-100 px-2.5 py-0.5 text-[11px] font-bold text-blue-700 tabular-nums">
                                {{ $streakStats['active_days_this_week'] }} / 5 hari target
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ $streakStats['active_days_this_week'] }} dari 5 hari target berdasarkan kehadiran komunitas</p>
                    </div>
                   @if($canShowStreakQr)
                        @php $tjsId = $todayJoinedSchedule->id; $tjsTitle = $todayJoinedSchedule->title; @endphp
                        <button type="button"
                            @click="qrOpenModal({{ $tjsId }}, '{{ addslashes($tjsTitle) }}')"
                            class="rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 px-4 py-2.5 sm:px-5 sm:py-3 text-xs sm:text-sm font-bold text-white shadow-sm hover:brightness-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 transition inline-flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span>Tampilkan QR Check-in Sesi Hari Ini</span>
                        </button>
                    @elseif($todayJoinedSchedule && !$todayJoinedSchedule->streak_enabled)
                        <p class="text-xs sm:text-sm text-slate-500 font-semibold py-1">Sesi hari ini tidak mengaktifkan fitur streak (presensi QR tidak diperlukan).</p>
                    @elseif($todayJoinedSchedule)
                        <p class="text-xs sm:text-sm text-slate-500 font-medium py-1">QR streak tidak tersedia untuk jadwal ini.</p>
                    @else
                        <p class="text-xs sm:text-sm text-slate-500 font-medium py-1">Tidak ada sesi terdaftar hari ini. Daftarkan diri ke jadwal untuk mendapatkan QR check-in.</p>
                    @endif
                </div>

                <div class="mt-5 grid grid-cols-4 gap-2 sm:grid-cols-7 sm:gap-3">
                    @foreach($weeklyStreakDays as $day)
                        @php
                            $dayCardClasses = $day['completed']
                                ? 'border-emerald-200 bg-emerald-50/90 text-emerald-900' . ($day['is_today'] ? ' ring-2 ring-blue-500/80 ring-offset-1' : '')
                                : ($day['is_today']
                                    ? 'border-blue-600 bg-blue-600 text-white shadow-sm shadow-blue-200/70'
                                    : 'border-slate-200/80 bg-slate-50/80 text-slate-500');
                            $dayBadgeClasses = $day['completed']
                                ? 'bg-[#10B981] text-white shadow-2xs'
                                : ($day['is_today']
                                    ? 'bg-white/20 text-white'
                                    : 'bg-white border border-slate-200/80 text-slate-400');
                        @endphp
                        <div class="rounded-xl border {{ $dayCardClasses }} p-2.5 sm:p-3 text-center transition-colors">
                            <span class="block text-[10px] font-bold uppercase tracking-wider {{ $day['is_today'] && !$day['completed'] ? 'text-blue-100' : ($day['completed'] ? 'text-emerald-700' : 'text-slate-400') }}">
                                {{ $day['label'] }}
                            </span>
                            <span class="mx-auto mt-2 flex h-7 w-7 items-center justify-center rounded-full {{ $dayBadgeClasses }}">
                                @if($day['completed'])
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                @elseif($day['is_today'])
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                    </svg>
                                @else
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-2 h-2 shrink-0" viewBox="0 0 8 8" fill="currentColor" aria-hidden="true">
                                        <circle cx="4" cy="4" r="3"/>
                                    </svg>
                                @endif
                            </span>
                            <span class="mt-1.5 block text-[10px] font-semibold leading-tight {{ $day['is_today'] && !$day['completed'] ? 'text-white' : ($day['completed'] ? 'text-emerald-700' : 'text-slate-400') }}">
                                {{ $day['completed'] ? 'Hadir' : ($day['is_today'] ? 'Hari ini' : '—') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- E. Kalender Konsistensi & Detail Aktivitas Terpilih --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 items-start">
                <div class="lg:col-span-7 xl:col-span-8 glass-card rounded-2xl border border-blue-100 p-4 sm:p-6">
                    <div class="mb-4 sm:mb-5 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h4 class="text-lg sm:text-xl font-extrabold text-slate-900">Kalender Konsistensi &amp; Streak Olahraga</h4>
                            <p class="mt-0.5 text-xs text-slate-500">Pilih tanggal untuk melihat sesi kehadiran yang terverifikasi</p>
                        </div>
                        <div class="flex items-center gap-1 rounded-xl border border-blue-100 bg-blue-50/80 p-1">
                            <button type="button" @click="streakShiftMonth(-1)" class="flex h-9 w-9 items-center justify-center rounded-lg text-blue-700 hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition-colors" aria-label="Bulan sebelumnya">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                                </svg>
                            </button>
                            <span class="min-w-28 sm:min-w-36 px-2 text-center text-xs sm:text-sm font-bold capitalize text-blue-800" x-text="streakMonth.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })"></span>
                            <button type="button" @click="streakShiftMonth(1)" :disabled="streakMonth.getFullYear() === new Date().getFullYear() && streakMonth.getMonth() >= new Date().getMonth()" class="flex h-9 w-9 items-center justify-center rounded-lg text-blue-700 hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition-colors" aria-label="Bulan berikutnya">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-7 gap-1 sm:gap-2">
                        <template x-for="day in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="day">
                            <div class="py-1.5 sm:py-2 text-center text-[10px] font-bold uppercase tracking-wider text-slate-400" x-text="day"></div>
                        </template>
                        <template x-for="date in streakCalendarCells()" :key="agendaDateKey(date)">
                            <button type="button" @click="streakSelectedDate = agendaDateKey(date)" :class="[
                                streakSelectedDate === agendaDateKey(date)
                                    ? 'bg-blue-50 text-blue-900 ring-2 ring-blue-600 shadow-2xs'
                                    : (streakActivityOn(date)
                                        ? 'bg-emerald-50/75 text-emerald-950 border-emerald-300 hover:bg-emerald-100/70'
                                        : (date.getMonth() === streakMonth.getMonth()
                                            ? (agendaDateKey(date) === agendaDateKey(new Date()) ? 'bg-blue-50/70 text-blue-700 border-blue-200 hover:bg-blue-100/60' : 'bg-slate-50/80 text-slate-700 border-slate-200/60 hover:bg-blue-50/70')
                                            : 'bg-slate-50/40 text-slate-300 border-transparent hover:bg-slate-100/60')),
                                streakSelectedDate === agendaDateKey(date) && streakActivityOn(date) ? 'border-emerald-400' : (streakSelectedDate === agendaDateKey(date) ? 'border-blue-600' : '')
                            ].join(' ')" class="relative flex flex-col justify-between min-h-12 sm:min-h-16 md:min-h-20 rounded-xl border p-1.5 sm:p-2 text-left transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                                <div class="flex items-center justify-between gap-1 w-full">
                                    <span class="text-[11px] sm:text-xs font-bold tabular-nums leading-none" x-text="date.getDate()"></span>
                                    <span x-show="streakActivityOn(date)" class="h-2 w-2 rounded-full bg-[#10B981] shrink-0" aria-label="Ada kehadiran terverifikasi"></span>
                                </div>
                                <div class="mt-1 flex items-center justify-between w-full">
                                    <span x-show="agendaDateKey(date) === agendaDateKey(new Date())" class="hidden sm:inline-block rounded bg-blue-600/10 px-1.5 py-0.5 text-[9px] font-bold text-blue-700">Hari ini</span>
                                    <span x-show="agendaDateKey(date) === agendaDateKey(new Date())" class="sm:hidden h-1.5 w-4 rounded-full bg-blue-600" aria-label="Hari ini"></span>
                                </div>
                            </button>
                        </template>
                    </div>

                    <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-x-5 gap-y-2 text-[11px] font-medium text-slate-500">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#10B981]"></span>
                            Kehadiran terverifikasi
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#2563EB]"></span>
                            Tanggal dipilih / Hari ini
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-full bg-slate-200 border border-slate-300"></span>
                            Tanpa aktivitas
                        </span>
                    </div>
                </div>

                <div class="lg:col-span-5 xl:col-span-4 space-y-5">
                    <div class="glass-card rounded-2xl border border-blue-100 p-5 sm:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-blue-600">Aktivitas Terverifikasi</span>
                                <h4 class="mt-1 text-base sm:text-lg font-extrabold text-slate-900 leading-snug" x-text="new Date(`${streakSelectedDate}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })"></h4>
                            </div>
                            <span class="shrink-0 rounded-lg bg-blue-50 border border-blue-100 px-2.5 py-1.5 text-xs font-bold text-blue-700 tabular-nums" x-text="`${streakActivitiesOnSelectedDate().length} sesi`"></span>
                        </div>

                        <div x-show="streakActivitiesOnSelectedDate().length === 0" class="mt-4 flex items-start gap-3 rounded-xl border border-slate-100 bg-slate-50/80 p-4 text-xs leading-relaxed text-slate-500">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0 text-slate-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>Belum ada kehadiran terverifikasi pada tanggal ini. Kehadiran dicatat oleh penyelenggara kegiatan.</span>
                        </div>

                        <div class="mt-4 space-y-3">
                            <template x-for="activity in streakActivitiesOnSelectedDate()" :key="activity.id">
                                <div class="rounded-xl border border-blue-100 bg-white p-3.5 sm:p-4 shadow-2xs transition-colors hover:border-blue-200">
                                    <div class="flex items-start justify-between gap-2">
                                        <strong class="text-sm font-bold text-slate-900 leading-snug" x-text="activity.title"></strong>
                                        <span class="shrink-0 text-xs font-bold text-blue-600 tabular-nums" x-text="activity.time ? `${activity.time} WIB` : ''"></span>
                                    </div>
                                    <p class="mt-1 text-xs text-slate-500" x-text="activity.community"></p>
                                    <div class="mt-2.5 flex items-center gap-2">
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 border border-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-[#10B981]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                            <span x-text="activity.method === 'qr_scan' ? 'Verifikasi QR' : (activity.method === 'auto' ? 'Verifikasi otomatis' : 'Verifikasi manual')"></span>
                                        </span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="glass-card rounded-2xl border border-blue-100 p-5">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="font-extrabold text-slate-900">Konsistensi Pekan Ini</h4>
                            @if(!empty($streakStats['this_week_done']))
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-1 text-xs font-bold text-emerald-700">
                                    <span class="h-1.5 w-1.5 rounded-full bg-[#10B981]"></span>
                                    Sudah Hadir
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-orange-50 border border-orange-200 px-2.5 py-1 text-xs font-bold text-orange-700">
                                    <span class="h-1.5 w-1.5 rounded-full bg-[#F97316]"></span>
                                    Belum Hadir
                                </span>
                            @endif
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-slate-500">Streak naik satu minggu bila ada minimal satu kegiatan valid dalam pekan Senin sampai Minggu.</p>
                        <div class="mt-3.5 flex flex-wrap items-center gap-2">
                            <span class="badge badge--blue">Global · {{ $streakStats['current'] ?? 0 }} minggu</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- F. Streak Global Mingguan (8 Minggu Terakhir) --}}
            <div class="glass-card rounded-2xl border border-blue-100 p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h4 class="text-lg sm:text-xl font-extrabold text-slate-900">Streak Global Mingguan</h4>
                            @if(!empty($streakStats['this_week_done']))
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-3 py-1 text-xs font-bold text-emerald-700">
                                    <span class="h-2 w-2 rounded-full bg-[#10B981]"></span>
                                    Sudah Ada Kegiatan Minggu Ini
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 border border-blue-200 px-3 py-1 text-xs font-bold text-blue-700">
                                    <span class="h-2 w-2 rounded-full bg-[#2563EB]"></span>
                                    Belum Ada Kegiatan Minggu Ini
                                </span>
                            @endif
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Minimal satu kegiatan valid per pekan (Senin–Minggu) untuk menjaga konsistensi streak.</p>
                    </div>
                    <div class="flex items-center gap-4 rounded-xl border border-slate-100 bg-slate-50/70 px-4 py-2.5">
                        <div class="text-left sm:text-right">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Streak Saat Ini</span>
                            <strong class="text-base sm:text-lg font-extrabold text-blue-700 tabular-nums">{{ $streakStats['current'] ?? 0 }} minggu</strong>
                        </div>
                        <div class="h-8 w-px bg-slate-200"></div>
                        <div class="text-left sm:text-right">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Rekor Streak</span>
                            <strong class="text-base sm:text-lg font-extrabold text-cyan-600 tabular-nums">{{ $streakStats['longest'] ?? 0 }} minggu</strong>
                        </div>
                    </div>
                </div>

                {{-- Strip 8 Minggu Terakhir --}}
                <div class="mt-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Riwayat 8 Minggu Terakhir</p>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] font-medium text-slate-500">
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-[#10B981]"></span> Berhasil</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-[#2563EB]"></span> Pekan Berjalan</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-slate-300"></span> Tanpa Kehadiran</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-4 sm:grid-cols-8 gap-2 sm:gap-2.5">
                        @foreach($streakStats['recent_weeks'] ?? [] as $rw)
                            @php
                                $rwCurrent = !empty($rw['is_current']);
                                $rwHasActivity = !empty($rw['has_activity']);
                                $rwCardClass = $rwHasActivity
                                    ? 'bg-emerald-50/90 border-emerald-200 text-emerald-900' . ($rwCurrent ? ' ring-2 ring-blue-600 ring-offset-1' : '')
                                    : ($rwCurrent
                                        ? 'bg-blue-50/90 border-blue-200 text-blue-900 ring-2 ring-blue-600 ring-offset-1'
                                        : 'bg-slate-50/90 border-slate-200/80 text-slate-400');
                                $rwIconWrapClass = $rwHasActivity
                                    ? 'bg-[#10B981] text-white shadow-xs'
                                    : ($rwCurrent
                                        ? 'bg-blue-600 text-white shadow-xs'
                                        : 'bg-slate-200/80 text-slate-400');
                            @endphp
                            <div class="flex flex-col items-center justify-center rounded-xl p-2.5 sm:p-3 border text-center transition-all {{ $rwCardClass }}">
                                <span class="text-[10px] font-bold uppercase tracking-wider {{ $rwHasActivity ? 'text-emerald-700' : ($rwCurrent ? 'text-blue-700' : 'text-slate-400') }}">{{ $rw['label'] }}</span>
                                <div class="my-1.5 flex h-7 w-7 items-center justify-center rounded-full {{ $rwIconWrapClass }}">
                                    @if($rwHasActivity)
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    @elseif($rwCurrent)
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    @else
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14"/>
                                        </svg>
                                    @endif
                                </div>
                                <span class="text-[10px] font-semibold leading-tight {{ $rwHasActivity ? 'text-emerald-700' : ($rwCurrent ? 'text-blue-700' : 'text-slate-400') }}">
                                    @if($rwCurrent)
                                        {{ $rwHasActivity ? 'Tercapai' : 'Minggu Ini' }}
                                    @else
                                        {{ $rwHasActivity ? 'Hadir' : 'Absen' }}
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- G & H. Riwayat Aktivitas Terverifikasi & Riwayat Gerak Poin --}}
            <div class="grid gap-6 xl:grid-cols-2">
                {{-- G. Riwayat Aktivitas Terverifikasi --}}
                <div class="glass-card rounded-2xl border border-blue-100 p-5 sm:p-6 flex flex-col justify-between">
                    <div>
                        <div class="mb-4 flex items-end justify-between gap-3">
                            <div>
                                <h4 class="text-lg font-extrabold text-slate-900">Riwayat Aktivitas Terverifikasi</h4>
                                <p class="mt-0.5 text-xs text-slate-500">Sesi yang tercatat pada tabel kehadiran</p>
                            </div>
                            <span class="badge badge--blue shrink-0 tabular-nums">{{ $streakStats['sessions'] }} sesi</span>
                        </div>
                        @if($verifiedActivities->isEmpty())
                            <div class="flex flex-col items-center justify-center rounded-xl border border-slate-100 bg-slate-50/80 p-6 text-center text-xs text-slate-500 gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                <span>Belum ada aktivitas dengan kehadiran terverifikasi.</span>
                            </div>
                        @else
                            <div class="divide-y divide-slate-100 rounded-xl border border-slate-100 bg-white overflow-hidden">
                                @foreach($verifiedActivities->take(7) as $activity)
                                    <div class="flex items-start gap-3.5 p-3.5 sm:p-4 transition-colors hover:bg-blue-50/40">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 border border-emerald-100 text-[#10B981] mt-0.5" aria-hidden="true">
                                            @if(($activity['method'] ?? '') === 'qr_scan')
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 14.625h1.5m3 0h1.5m-4.5 3h4.5m-4.5 2.25h1.5m3 0h1.5"/>
                                                </svg>
                                            @else
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                </svg>
                                            @endif
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <strong class="text-sm font-bold text-slate-900 leading-snug">{{ $activity['title'] }}</strong>
                                                <span class="shrink-0 rounded-full bg-emerald-50 border border-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Terverifikasi</span>
                                            </div>
                                            <p class="mt-0.5 text-xs text-slate-600 truncate">{{ $activity['community'] }}</p>
                                            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500">
                                                <span class="inline-flex items-center gap-1">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                                                    </svg>
                                                    {{ \Carbon\Carbon::parse($activity['date'])->translatedFormat('d F Y') }} &middot; {{ $activity['time'] ?? '--:--' }} WIB
                                                </span>
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                                    {{ $activity['method'] === 'qr_scan' ? 'QR' : ($activity['method'] === 'auto' ? 'Otomatis' : 'Manual') }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @if($verifiedActivities->isNotEmpty())
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                            <span class="text-[11px] text-slate-400">
                                Menampilkan {{ min(7, $verifiedActivities->count()) }} dari {{ number_format($streakStats['sessions'], 0, ',', '.') }} sesi
                            </span>
                            <a href="{{ route('user.history.activities') }}"
                               class="inline-flex items-center gap-1.5 rounded-xl bg-blue-50 hover:bg-blue-100 border border-blue-100 px-3.5 py-2 text-xs font-bold text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition">
                                <span>Lihat Seluruhnya</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                                </svg>
                            </a>
                        </div>
                    @endif
                </div>

                {{-- H. Riwayat Gerak Poin --}}
                <div class="glass-card rounded-2xl border border-blue-100 p-5 sm:p-6 flex flex-col justify-between">
                    <div>
                        <div class="mb-4 flex items-end justify-between gap-3">
                            <div>
                                <h4 class="text-lg font-extrabold text-slate-900">Riwayat Gerak Poin</h4>
                                <p class="mt-0.5 text-xs text-slate-500">Transaksi poin yang tersimpan pada akunmu</p>
                            </div>
                            <span class="rounded-full bg-cyan-50 border border-cyan-100 px-3 py-1 text-[10px] font-bold text-cyan-700 shrink-0 tabular-nums">
                                {{ number_format($pointsStats['total_count'] ?? $pointsHistory->count(), 0, ',', '.') }} transaksi
                            </span>
                        </div>
                        @if($pointsHistory->isEmpty())
                            <div class="flex flex-col items-center justify-center rounded-xl border border-slate-100 bg-slate-50/80 p-6 text-center text-xs text-slate-500 gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                                <span>Belum ada transaksi poin. Poin akan muncul setelah transaksi dicatat pada akunmu.</span>
                            </div>
                        @else
                            <div class="divide-y divide-slate-100 rounded-xl border border-slate-100 bg-white overflow-hidden">
                                @foreach($pointsHistory->take(7) as $point)
                                    @php $isPositivePoint = $point->points >= 0; @endphp
                                    <div class="flex items-start justify-between gap-3.5 p-3.5 sm:p-4 transition-colors hover:bg-blue-50/40">
                                        <div class="flex items-start gap-3 min-w-0">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl mt-0.5 {{ $isPositivePoint ? 'bg-[#84CC16]/15 border border-[#84CC16]/30 text-[#4D7C0F]' : 'bg-orange-50 border border-orange-200/70 text-orange-700' }}" aria-hidden="true">
                                                @if($isPositivePoint)
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25"/>
                                                    </svg>
                                                @else
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 4.5l15 15m0 0V8.25m0 11.25H8.25"/>
                                                    </svg>
                                                @endif
                                            </span>
                                            <div class="min-w-0">
                                                <strong class="block text-sm font-bold text-slate-900 leading-snug">{{ $point->description ?: ucfirst(str_replace('_', ' ', $point->source)) }}</strong>
                                                <span class="mt-0.5 block text-[11px] text-slate-500">{{ $point->created_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y · H:i') }} WIB</span>
                                                <span class="mt-0.5 block text-[10px] font-medium text-slate-400">Saldo setelah transaksi: {{ number_format($point->balance_after, 0, ',', '.') }} poin</span>
                                            </div>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-extrabold tabular-nums {{ $isPositivePoint ? 'bg-emerald-50 border border-emerald-200/70 text-emerald-700' : 'bg-orange-50 border border-orange-200/70 text-orange-700' }}">
                                            {{ $point->points > 0 ? '+' : '' }}{{ number_format($point->points, 0, ',', '.') }} pts
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @if($pointsHistory->isNotEmpty())
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                            <span class="text-[11px] text-slate-400">
                                Menampilkan {{ min(7, $pointsHistory->count()) }} dari {{ number_format($pointsStats['total_count'] ?? $pointsHistory->count(), 0, ',', '.') }} transaksi
                            </span>
                            <a href="{{ route('user.history.points') }}"
                               class="inline-flex items-center gap-1.5 rounded-xl bg-blue-50 hover:bg-blue-100 border border-blue-100 px-3.5 py-2 text-xs font-bold text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 transition">
                                <span>Lihat Seluruhnya</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                                </svg>
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        {{-- ============================================================
             7. MODUL 5: MENU EDUKASI KESEHATAN
             ============================================================ --}}
        @php
            $dashboardPublishedContents = \App\Models\Content::query()
                ->where('status', 'published')
                ->orderByDesc('published_at')
                ->get();

            $cardThemes = [
                ['border' => 'border-blue-100', 'bar' => 'from-blue-600 to-cyan-400', 'badge' => 'badge--blue', 'link' => 'text-blue-600'],
                ['border' => 'border-emerald-100', 'bar' => 'from-emerald-500 to-teal-400', 'badge' => 'badge--green', 'link' => 'text-emerald-600'],
                ['border' => 'border-amber-100', 'bar' => 'from-amber-500 to-orange-400', 'badge' => 'badge--amber', 'link' => 'text-amber-600'],
            ];

            $typeLabels = [
                'tip' => 'Tips',
                'article' => 'Artikel',
                'announcement' => 'Pengumuman',
                'news' => 'Berita',
            ];

            $eduArticleIds = $dashboardPublishedContents->pluck('id')->values();
        @endphp
        <section x-show="activeSection === 'edukasi'" x-cloak class="space-y-6"
                 x-data="{
                    eduPage: 1,
                    eduPerPage: 6,
                    eduIds: @js($eduArticleIds),
                    get eduTotalPages() {
                        return Math.max(1, Math.ceil(this.eduIds.length / this.eduPerPage));
                    },
                    get eduPageIds() {
                        const safe = Math.min(Math.max(1, this.eduPage), this.eduTotalPages);
                        const start = (safe - 1) * this.eduPerPage;
                        return this.eduIds.slice(start, start + this.eduPerPage);
                    },
                    get eduRangeStart() {
                        if (this.eduIds.length === 0) return 0;
                        return (this.eduPage - 1) * this.eduPerPage + 1;
                    },
                    get eduRangeEnd() {
                        return Math.min(this.eduIds.length, this.eduPage * this.eduPerPage);
                    },
                    setEduPage(page) {
                        if (typeof page !== 'number') return;
                        this.eduPage = Math.min(Math.max(1, page), this.eduTotalPages);
                        this.$nextTick(() => {
                            this.$refs.eduTop?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        });
                    }
                 }">
            <div x-ref="eduTop" class="glass-card rounded-2xl p-5 sm:p-6 border border-blue-100 shadow-xs flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-lg font-bold text-slate-900 tracking-tight">Edukasi &amp; Tips Olahraga</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Panduan praktis menjaga performa tubuh, hidrasi, dan pemulihan dari praktisi olahraga</p>
                </div>
                @if($dashboardPublishedContents->isNotEmpty())
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-blue-50 border border-blue-100 text-[11px] font-bold text-blue-700">
                        {{ $dashboardPublishedContents->count() }} Artikel Tersedia
                    </span>
                @endif
            </div>

            {{-- Editorial 3-col (6 item per halaman dengan Alpine pagination) --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                @forelse($dashboardPublishedContents as $article)
                    @php
                        $theme = $cardThemes[$loop->index % count($cardThemes)];
                        $typeLabel = $typeLabels[$article->type] ?? ucfirst($article->type);
                    @endphp
                    <div x-show="eduPageIds.includes({{ $article->id }})"
                         class="glass-card rounded-2xl overflow-hidden border {{ $theme['border'] }} flex flex-col hover:-translate-y-1 transition-transform duration-200">
                        <div class="h-3 bg-gradient-to-r {{ $theme['bar'] }}"></div>
                        <div class="p-6 flex flex-col flex-1">
                            <span class="badge {{ $theme['badge'] }} mb-3 self-start">{{ $typeLabel }}</span>
                            <h4 class="text-base font-bold text-slate-900 leading-snug">
                                <a href="{{ route('user.edukasi.show', $article->slug) }}" class="hover:opacity-80 transition-opacity">
                                    {{ $article->title }}
                                </a>
                            </h4>
                            <p class="text-xs text-slate-500 mt-2 leading-relaxed flex-1">
                                {{ $article->excerpt ?: \Illuminate\Support\Str::limit($article->body, 130) }}
                            </p>
                            <div class="mt-5 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                                <span>
                                    {{ $article->published_at?->translatedFormat('d M Y') ?? 'Terbit' }}
                                </span>
                                <a href="{{ route('user.edukasi.show', $article->slug) }}"
                                class="{{ $theme['link'] }} font-semibold hover:underline inline-flex items-center gap-1">
                                    <span>Baca</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-span-full glass-card rounded-2xl p-8 text-center text-xs text-slate-500">
                        Belum ada konten edukasi yang diterbitkan.
                    </div>
                @endforelse
            </div>

            {{-- Alpine Pagination Bar (6 artikel per halaman, tanpa reload) --}}
            <div x-show="eduTotalPages > 1" x-cloak class="glass-card rounded-2xl p-3.5 sm:px-5 sm:py-4 flex flex-col sm:flex-row items-center justify-between gap-3 border border-blue-100/80">
                <p class="text-xs text-slate-500 font-medium">
                    Menampilkan <span class="font-bold text-slate-800" x-text="eduRangeStart + '–' + eduRangeEnd"></span> dari <span class="font-bold text-slate-800" x-text="eduIds.length"></span> artikel
                </p>

                <nav class="flex items-center gap-1.5 flex-wrap justify-center" aria-label="Paginasi Edukasi">
                    <button type="button"
                            @click="setEduPage(eduPage - 1)"
                            :disabled="eduPage <= 1"
                            :class="eduPage <= 1 ? 'opacity-40 cursor-not-allowed text-slate-400 bg-slate-50' : 'text-slate-700 bg-white hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 cursor-pointer active:scale-95'"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold transition-all">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                        </svg>
                        <span class="hidden sm:inline">Sebelumnya</span>
                    </button>

                    <template x-for="p in eduTotalPages" :key="'edu-p-' + p">
                        <button type="button"
                                @click="setEduPage(p)"
                                :aria-current="eduPage === p ? 'page' : false"
                                :class="eduPage === p
                                    ? 'bg-gradient-to-r from-blue-600 to-cyan-500 text-white border-transparent shadow-sm shadow-blue-500/25'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200'"
                                class="min-w-[34px] h-[34px] px-2.5 rounded-xl border text-xs font-bold transition-all cursor-pointer active:scale-95"
                                x-text="p"></button>
                    </template>

                    <button type="button"
                            @click="setEduPage(eduPage + 1)"
                            :disabled="eduPage >= eduTotalPages"
                            :class="eduPage >= eduTotalPages ? 'opacity-40 cursor-not-allowed text-slate-400 bg-slate-50' : 'text-slate-700 bg-white hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 cursor-pointer active:scale-95'"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold transition-all">
                        <span class="hidden sm:inline">Berikutnya</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                        </svg>
                    </button>
                </nav>
            </div>
        </section>

        {{-- ============================================================
             8. MODUL 6: RIWAYAT AKTIVITAS USER
             ============================================================ --}}
        <section x-show="activeSection === 'riwayat'" x-cloak class="space-y-6">
            <div class="glass-card rounded-2xl p-5 sm:p-6 border border-blue-100 shadow-xs">
                <h3 class="text-lg font-bold text-slate-900 tracking-tight">Riwayat Aktivitas &amp; Keanggotaan</h3>
                <p class="text-xs text-slate-500 mt-0.5">Daftar komunitas yang kamu ikuti serta rekap sesi latihan aktif</p>
            </div>

            @if($userMemberships->isEmpty())
                <div class="glass-card rounded-2xl p-12 text-center max-w-lg mx-auto">
                    <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-500 flex items-center justify-center mx-auto mb-4 border border-blue-100">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                    </div>
                    <h4 class="text-base font-bold text-slate-900 mb-1">Belum Bergabung dengan Komunitas</h4>
                    <p class="text-xs text-slate-500 leading-relaxed mb-6">
                        Kamu belum terdaftar di komunitas manapun. Temukan klub lari, basket, atau badminton favoritmu dan mulai berolahraga bersama.
                    </p>
                    <button type="button" @click="setSection('komunitas')" class="btn-primary">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
                        Cari Komunitas Sekarang
                    </button>
                </div>
            @else
                <div class="glass-card rounded-2xl overflow-hidden border border-blue-100 shadow-xs">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-blue-50/60 border-b border-blue-100 text-slate-700 font-bold">
                                    <th class="py-3.5 px-5">Komunitas</th>
                                    <th class="py-3.5 px-5">Cabor</th>
                                    <th class="py-3.5 px-5">Kota</th>
                                    <th class="py-3.5 px-5">Status Keanggotaan</th>
                                    <th class="py-3.5 px-5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($userMemberships as $m)
                                    <tr class="hover:bg-blue-50/30 transition-colors">
                                        <td class="py-3 px-5 font-bold text-slate-900">
                                            {{ $m->community?->name ?? 'Komunitas' }}
                                        </td>
                                        <td class="py-3 px-5">
                                            <span class="badge badge--blue">{{ ucfirst($m->community?->sport_category ?? '-') }}</span>
                                        </td>
                                        <td class="py-3 px-5 text-slate-500">
                                            {{ $m->community?->city ?? '-' }}
                                        </td>
                                        <td class="py-3 px-5">
                                            <span class="badge badge--green badge--pulse">
                                                {{ ucfirst($m->status ?? 'Aktif') }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-5 text-right">
                                            <button type="button"
                                                    @click="openMembershipDetail(
                                                        {{ (int) ($m->community?->id ?? 0) }},
                                                        @js($m->community?->name ?? 'Komunitas'),
                                                        @js(ucfirst($m->community?->sport_category ?? '-')),
                                                        @js($m->community?->city ?? '-'),
                                                        @js(ucfirst($m->status ?? 'Aktif'))
                                                    )"
                                                    class="text-blue-600 hover:text-blue-800 font-semibold text-xs transition-colors cursor-pointer">
                                                Lihat Detail &rarr;
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </section>

        {{-- ============================================================
             DETAIL RIWAYAT AKTIVITAS & REKAP SESI MODAL
             ============================================================ --}}
        <div
            x-show="activityDetailModalOpen"
            x-cloak
            @keydown.escape.window="activityDetailModalOpen = false"
            class="fixed inset-0 z-[998] !mt-0 flex items-center justify-center p-4 sm:p-6"
            role="dialog" aria-modal="true" aria-labelledby="activity-detail-modal-title">

            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" @click="activityDetailModalOpen = false"></div>

            <div class="relative z-10 w-full max-w-2xl rounded-3xl bg-white shadow-2xl ring-1 ring-blue-100 overflow-hidden transform transition-all my-auto max-h-[88vh] flex flex-col">
                <div class="flex items-center justify-between bg-gradient-to-r from-blue-600 to-cyan-500 px-5 sm:px-6 py-4 text-white shrink-0">
                    <div class="min-w-0 pr-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 id="activity-detail-modal-title" class="text-base sm:text-lg font-extrabold text-white truncate" x-text="selectedMembershipDetail?.communityName || 'Detail Aktivitas'"></h2>
                            <span class="px-2 py-0.5 rounded-full bg-white/20 text-[10px] font-bold text-white" x-text="selectedMembershipDetail?.membershipStatus || 'Aktif'"></span>
                        </div>
                        <p class="mt-0.5 text-xs text-blue-100 font-medium">
                            <span x-text="selectedMembershipDetail?.sportCategory || '-'"></span> &bull; <span x-text="selectedMembershipDetail?.city || '-'"></span>
                        </p>
                    </div>
                    <button type="button" @click="activityDetailModalOpen = false" class="rounded-xl p-1.5 text-white/80 hover:bg-white/20 hover:text-white transition shrink-0 cursor-pointer" aria-label="Tutup">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="p-5 sm:p-6 overflow-y-auto space-y-5">
                    {{-- Rekap singkat --}}
                    <div class="grid grid-cols-3 gap-3">
                        <div class="p-3.5 rounded-2xl bg-blue-50/70 border border-blue-100 text-center">
                            <span class="text-[11px] font-semibold text-slate-500 block">Total Event Diikuti</span>
                            <span class="text-lg font-extrabold text-slate-900" x-text="selectedMembershipDetail?.activities?.length || 0">0</span>
                        </div>
                        <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-100 text-center">
                            <span class="text-[11px] font-semibold text-slate-500 block">Sesi Aktif</span>
                            <span class="text-lg font-extrabold text-emerald-700" x-text="selectedMembershipDetail?.activeCount || 0">0</span>
                        </div>
                        <div class="p-3.5 rounded-2xl bg-cyan-50/70 border border-cyan-100 text-center">
                            <span class="text-[11px] font-semibold text-slate-500 block">Sudah Hadir</span>
                            <span class="text-lg font-extrabold text-cyan-700" x-text="selectedMembershipDetail?.attendedCount || 0">0</span>
                        </div>
                    </div>

                    {{-- Daftar jadwal / event yang diikuti --}}
                    <div class="space-y-2.5">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Daftar Jadwal &amp; Event yang Diikuti</h4>

                        <template x-if="!selectedMembershipDetail || selectedMembershipDetail.activities.length === 0">
                            <div class="p-8 rounded-2xl bg-slate-50 border border-dashed border-slate-200 text-center space-y-2">
                                <p class="text-sm font-bold text-slate-700">Belum ada jadwal atau event yang diikuti</p>
                                <p class="text-xs text-slate-500">Kamu belum mendaftar ke sesi latihan atau event apa pun di komunitas ini.</p>
                            </div>
                        </template>

                        <template x-for="act in (selectedMembershipDetail?.activities || [])" :key="act.kind + '-' + act.id">
                            <div class="p-4 rounded-2xl border border-slate-200/80 bg-slate-50/50 hover:bg-blue-50/30 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="space-y-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                              :class="act.kind === 'Event' ? 'bg-indigo-100 text-indigo-700' : 'bg-blue-100 text-blue-700'"
                                              x-text="act.kind"></span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                              :class="act.is_active_session ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                                              x-text="act.is_active_session ? 'Aktif' : 'Selesai'"></span>
                                    </div>
                                    <h5 class="text-sm font-bold text-slate-900 truncate" x-text="act.title"></h5>
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-500">
                                        <span x-text="act.date_formatted"></span>
                                        <span x-text="act.time"></span>
                                        <span class="truncate" x-text="act.location"></span>
                                    </div>
                                </div>
                                <div class="shrink-0">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold"
                                          :class="{
                                              'bg-emerald-100 text-emerald-700': act.status_raw === 'attended',
                                              'bg-blue-100 text-blue-700': act.status_raw === 'registered',
                                              'bg-amber-100 text-amber-700': act.status_raw === 'waiting_list' || act.status_raw === 'waiting_payment'
                                          }"
                                          x-text="act.status_label"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="px-5 sm:px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end shrink-0">
                    <button type="button" @click="activityDetailModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-bold transition-colors cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        {{-- ============================================================
             MODAL DETAIL JADWAL / AGENDA (Root x-data agar bisa dibuka dari semua section)
             ============================================================ --}}
        <div x-show="scheduleDetailModalOpen"
             x-cloak
             class="fixed inset-0 z-[70] !mt-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             @keydown.escape.window="scheduleDetailModalOpen = false">
            <template x-if="modalScheduleItem">
                <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-slate-100 relative space-y-5"
                     @click.away="scheduleDetailModalOpen = false">

                    {{-- Close button --}}
                    <button type="button" @click="scheduleDetailModalOpen = false" class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                    {{-- Badges --}}
                    <div class="flex items-center gap-2 flex-wrap pr-8">
                        <span :class="modalScheduleItem.type === 'latihan_rutin' ? 'bg-blue-100 text-blue-700' : 'bg-cyan-100 text-cyan-700'" class="rounded-full px-2.5 py-0.5 text-[10px] font-bold" x-text="modalScheduleItem.type === 'latihan_rutin' ? 'Latihan Rutin' : modalScheduleItem.type"></span>
                        <span x-show="modalScheduleItem.level_label" :class="modalScheduleItem.level_badge_class || 'bg-slate-100 text-slate-700 border-slate-200'" class="rounded-full px-2.5 py-0.5 text-[10px] font-bold border" x-text="modalScheduleItem.level_label"></span>
                        <span x-show="modalScheduleItem.is_recurring" class="rounded-full bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold text-indigo-700 inline-flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                            </svg>
                            <span>Seri</span>
                        </span>
                        <span x-show="modalScheduleItem.streak_enabled" class="rounded-full bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-700 inline-flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z"/>
                            </svg>
                            <span>Streak Aktif</span>
                        </span>
                        <span x-show="modalScheduleItem.is_finished" class="rounded-full bg-slate-100 border border-slate-200 px-2 py-0.5 text-[10px] font-bold text-slate-600 inline-flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                            <span>Selesai</span>
                        </span>
                    </div>

                    {{-- Judul & Deskripsi --}}
                    <div>
                        <h3 class="text-xl font-extrabold text-slate-900 leading-snug" x-text="modalScheduleItem.title"></h3>
                        <p class="text-xs text-slate-500 mt-1" x-text="modalScheduleItem.description || `Kegiatan olahraga bersama ${modalScheduleItem.community}.`"></p>
                    </div>

                    {{-- Detail Box --}}
                    <div class="p-4 rounded-2xl bg-blue-50/70 border border-blue-100 space-y-3 text-xs">
                        <div class="flex items-start gap-2.5">
                            <span class="text-base shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </span>
                            <div>
                                <span class="block font-bold text-slate-900" x-text="modalScheduleItem.date_formatted || (modalScheduleItem.date ? new Date(`${modalScheduleItem.date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : `${modalScheduleItem.start} ${modalScheduleItem.timezone_label || 'WIB'}`)"></span>
                                <span class="text-slate-500 font-medium" x-text="`${modalScheduleItem.start}${modalScheduleItem.end ? ` – ${modalScheduleItem.end}` : ''} ${modalScheduleItem.timezone_label || 'WIB'}`"></span>
                            </div>
                        </div>

                        <div class="flex items-start gap-2.5">
                            <span class="text-base shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                            </span>
                            <div class="space-y-1 min-w-0">
                                <span class="block font-bold text-slate-900 break-words" x-text="modalScheduleItem.location || 'Lokasi belum ditentukan'"></span>
                                <div>
                                    <span class="text-slate-500">Komunitas: </span>
                                    <a x-show="modalScheduleItem.community_url"
                                       :href="modalScheduleItem.community_url"
                                       class="font-bold text-blue-600 hover:underline"
                                       x-text="modalScheduleItem.community"></a>
                                    <span x-show="!modalScheduleItem.community_url"
                                          class="text-slate-600 font-medium"
                                          x-text="modalScheduleItem.community"></span>
                                </div>
                                <template x-if="modalScheduleItem.maps_url">
                                    <a :href="modalScheduleItem.maps_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-blue-600 hover:underline font-bold">
                                        <span>Buka di Google Maps</span>
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                        </svg>
                                    </a>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            <div class="flex items-start gap-2">
                                <span class="shrink-0 text-slate-600 mt-0.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                </span>
                                <div>
                                    <span class="block font-bold text-slate-900">Kuota &amp; Sisa Slot</span>
                                    <span class="text-slate-600"
                                          x-text="modalScheduleItem.capacity !== null ? `${modalScheduleItem.filled || 0}/${modalScheduleItem.capacity} terisi · Sisa ${modalScheduleItem.remaining} slot` : `${modalScheduleItem.filled || 0} peserta · Tanpa batas slot`"></span>
                                </div>
                            </div>

                            <div>
                                <span class="block font-bold text-slate-900">Info Streak</span>
                                <span :class="modalScheduleItem.streak_enabled ? 'text-emerald-700 font-semibold' : 'text-slate-500'"
                                      x-text="modalScheduleItem.streak_enabled ? 'Ya (Menambah Streak Mingguan)' : 'Tidak'"></span>
                            </div>

                            <div x-show="modalScheduleItem.is_paid || modalScheduleItem.kind === 'event'">
                                <span class="block font-bold text-slate-900">Biaya Pendaftaran</span>
                                <span :class="modalScheduleItem.is_paid ? 'text-amber-700 font-bold' : 'text-emerald-700 font-semibold'"
                                      x-text="modalScheduleItem.fee_formatted || 'Gratis'"></span>
                            </div>

                            <div>
                                <span class="block font-bold text-slate-900">Status Pendaftaran</span>
                                <span class="font-semibold"
                                      :class="isJoinedItem(modalScheduleItem) ? 'text-emerald-700' : (modalScheduleItem.is_full ? 'text-rose-600' : 'text-slate-600')"
                                      x-text="isJoinedItem(modalScheduleItem) ? (modalScheduleItem.participant_status_label || 'Sudah Ikut') : (modalScheduleItem.is_full ? 'Penuh' : 'Belum Terdaftar')"></span>
                            </div>

                            <div x-show="modalScheduleItem.is_paid && isJoinedItem(modalScheduleItem)" class="sm:col-span-2 flex items-center justify-between gap-2 rounded-xl bg-white border border-blue-200 p-2.5">
                                <div>
                                    <span class="block font-bold text-slate-900">Status Pembayaran</span>
                                    <span class="text-amber-700 font-semibold" x-text="modalScheduleItem.payment_status_label || 'Menunggu Pembayaran'"></span>
                                </div>
                                <a x-show="modalScheduleItem.payment_url"
                                   :href="modalScheduleItem.payment_url"
                                   class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold shrink-0">
                                    Halaman Pembayaran &rarr;
                                </a>
                            </div>
                        </div>
                    </div>

                    {{-- Action Footer --}}
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap">
                        <button type="button" @click="scheduleDetailModalOpen = false" class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 transition">
                            Tutup
                        </button>

                        <div>
                            {{-- Jika sudah terdaftar --}}
                            <template x-if="isJoinedItem(modalScheduleItem)">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        <span>Terdaftar</span>
                                    </span>
                                    <template x-if="modalScheduleItem && modalScheduleItem.kind === 'schedule' && modalScheduleItem.streak_enabled && (modalScheduleItem.is_today || modalScheduleItem.date === (new Date().toLocaleDateString('sv-SE')) || modalScheduleItem.date === agendaDateKey(new Date())) && !modalScheduleItem.is_finished">
                                        <button type="button"
                                                @click="scheduleDetailModalOpen = false; qrOpenModal(parseInt(modalScheduleItem.raw_id || modalScheduleItem.id.replace('schedule-','')), modalScheduleItem.title)"
                                                class="px-4 py-2 rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 hover:brightness-105 text-white text-xs font-black shadow-sm transition flex items-center gap-1.5">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                            <span>Tampilkan QR Check-in</span>
                                        </button>
                                    </template>
                                    <template x-if="modalScheduleItem.kind === 'schedule' && !modalScheduleItem.is_finished">
                                        <form method="POST" action="{{ route('user.participation.cancel') }}" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan keikutsertaan dalam jadwal ini?')">
                                            @csrf
                                            <input type="hidden" name="type" value="schedule">
                                            <input type="hidden" name="id" :value="modalScheduleItem.raw_id || modalScheduleItem.id.replace('schedule-','')">
                                            <button type="submit" class="px-4 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                                Batalkan
                                            </button>
                                        </form>
                                    </template>
                                </div>
                            </template>

                            {{-- Jika belum terdaftar --}}
                            <template x-if="!isJoinedItem(modalScheduleItem)">
                                <div class="space-y-2">
                                    <template x-if="modalScheduleItem.kind === 'schedule'">
                                        <form method="POST" :action="`/user/schedules/${modalScheduleItem.raw_id || modalScheduleItem.id.replace('schedule-','')}/join`">
                                            @csrf
                                            <button type="submit"
                                                    :disabled="modalScheduleItem.is_full || modalScheduleItem.is_finished"
                                                    :class="(modalScheduleItem.is_full || modalScheduleItem.is_finished) ? 'bg-slate-200 text-slate-500 cursor-not-allowed' : 'btn-primary'"
                                                    class="px-5 py-2.5 rounded-xl font-bold text-xs transition shadow-xs"
                                                    x-text="modalScheduleItem.is_finished ? 'Sesi Telah Selesai' : (modalScheduleItem.is_full ? 'Penuh' : 'Ikuti')">
                                            </button>
                                        </form>
                                    </template>
                                    <template x-if="modalScheduleItem.kind === 'event'">
                                        <form method="POST" :action="`/user/events/${modalScheduleItem.id.replace('event-','')}/join`">
                                            @csrf
                                            <button type="submit"
                                                    :disabled="modalScheduleItem.is_full || modalScheduleItem.is_finished || modalScheduleItem.is_registration_closed"
                                                    :class="(modalScheduleItem.is_full || modalScheduleItem.is_finished || modalScheduleItem.is_registration_closed) ? 'bg-slate-200 text-slate-500 cursor-not-allowed' : 'btn-primary'"
                                                    class="px-5 py-2.5 rounded-xl font-bold text-xs transition shadow-xs"
                                                    x-text="modalScheduleItem.is_finished ? 'Event Telah Selesai' : (modalScheduleItem.is_registration_closed ? 'Pendaftaran Ditutup' : (modalScheduleItem.is_full ? 'Penuh' : (modalScheduleItem.is_paid ? `Ikuti · ${modalScheduleItem.fee_formatted}` : 'Ikuti')))">
                                            </button>
                                        </form>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                </div>
            </template>
        </div>

        {{-- ============================================================
             QR CHECK-IN MODAL (User side) — Berada di dalam x-data
             ============================================================ --}}
        <div
            x-show="qrOpen"
            x-cloak
            @keydown.escape.window="qrCloseModal()"
            class="fixed inset-0 z-[999] !mt-0 flex items-center justify-center p-4 sm:p-6"
            role="dialog" aria-modal="true" aria-labelledby="qr-modal-title">

            {{-- Backdrop --}}
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" @click="qrCloseModal()"></div>

            {{-- Panel --}}
            <div class="relative z-10 w-full max-w-sm sm:max-w-md rounded-3xl bg-white shadow-2xl ring-1 ring-blue-100 overflow-hidden transform transition-all my-auto max-h-[90vh] flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between bg-gradient-to-r from-blue-600 to-cyan-500 px-5 py-4 text-white shrink-0">
                    <div class="min-w-0 pr-2">
                        <h2 id="qr-modal-title" class="text-base font-extrabold text-white flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span>QR Code Check-in</span>
                        </h2>
                        <p class="mt-0.5 text-xs text-blue-100 font-semibold truncate" x-text="qrScheduleTitle"></p>
                    </div>
                    <button type="button" @click="qrCloseModal()" class="rounded-xl p-1.5 text-white/80 hover:bg-white/20 hover:text-white transition shrink-0" aria-label="Tutup">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Body (Scrollable on small mobile screens) --}}
                <div class="p-5 sm:p-6 text-center overflow-y-auto space-y-4">

                    {{-- Loading --}}
                    <div x-show="qrLoading" class="flex flex-col items-center justify-center gap-3 py-10">
                        <div class="h-10 w-10 animate-spin rounded-full border-4 border-blue-200 border-t-blue-600"></div>
                        <p class="text-xs text-slate-500 font-bold">Membuat QR Check-in Anda...</p>
                    </div>

                    {{-- Error --}}
                    <div x-show="!qrLoading && qrError" class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs sm:text-sm text-rose-700 font-semibold" x-text="qrError"></div>

                    {{-- Success (checked in) --}}
                    <div x-show="!qrLoading && qrCheckedIn" class="flex flex-col items-center gap-4 py-3">
                        <div class="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 shadow-xs">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                        </div>
                        <div>
                            <span class="inline-block text-[11px] font-extrabold uppercase px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 tracking-wider mb-1">
                                Kehadiran Terverifikasi
                            </span>
                            <h3 class="text-xl font-black text-slate-900">Check-in Berhasil!</h3>
                            <p class="mt-1 text-xs text-slate-500" x-text="qrScheduleTitle"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-3 w-full">
                            <div class="rounded-2xl bg-blue-50 border border-blue-100 p-3 text-center">
                                <p class="text-[10px] text-blue-500 font-bold uppercase tracking-wider">Gerak Poin</p>
                                <p class="text-2xl font-black text-blue-700 mt-0.5" x-text="'+' + qrPointsAwarded"></p>
                            </div>
                            <div class="rounded-2xl bg-cyan-50 border border-cyan-100 p-3 text-center">
                                <p class="text-[10px] text-cyan-600 font-bold uppercase tracking-wider">Streak Konsisten</p>
                                <p class="text-2xl font-black text-cyan-700 mt-0.5" x-text="qrCurrentStreak + ' Pekan'"></p>
                            </div>
                        </div>

                        <p class="text-[11px] text-slate-400">
                            Check-in pada pukul <span class="font-bold text-slate-700" x-text="qrCheckedAt"></span> WIB oleh penyedia komunitas.
                        </p>

                        <button type="button" @click="qrCloseModal(); window.location.reload();"
                                class="w-full rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 py-3 text-xs font-bold text-white shadow-md hover:brightness-105 transition">
                            Selesai
                        </button>
                    </div>

                    {{-- QR Display --}}
                    <div x-show="!qrLoading && !qrError && !qrCheckedIn" class="flex flex-col items-center gap-3">
                        {{-- QR canvas wrapper (with pulse glow and clean border) --}}
                        <div class="p-3 rounded-2xl bg-gradient-to-br from-blue-50 to-cyan-50 border-2 border-blue-200 shadow-inner inline-flex items-center justify-center">
                            <div id="qr-canvas-container" class="bg-white p-2 rounded-xl shadow-xs"></div>
                        </div>

                        {{-- User ID & Name --}}
                        <div class="text-center">
                            <p class="text-sm font-black text-slate-900">{{ $user->name }}</p>
                            <p class="text-xs text-blue-600 font-bold tracking-wide">ID Peserta: #{{ $user->id }}</p>
                        </div>

                        {{-- Countdown & Rotasi --}}
                        <div class="flex items-center justify-center gap-4 text-xs font-semibold text-slate-600 bg-slate-50 py-2 px-4 rounded-xl border border-slate-200 w-full">
                            <span>Masa Berlaku: <strong class="text-blue-700" x-text="qrExpiresIn + ' dtk'"></strong></span>
                            <span class="text-slate-300">|</span>
                            <span>Rotasi Otomatis: <strong class="text-cyan-700" x-text="qrRotateIn + ' dtk'"></strong></span>
                        </div>

                        {{-- Warning Box --}}
                        <div class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-[11px] text-amber-900 font-medium text-left leading-relaxed w-full flex items-start gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0 text-amber-600 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                            <span>
                                <strong>Penting:</strong> Tunjukkan layar ini secara langsung ke kamera penyedia. Jangan membagikan tangkapan layar (*screenshot*) karena kode QR berputar otomatis demi keamanan.
                            </span>
                        </div>

                        {{-- Polling status indicator --}}
                        <div class="flex items-center gap-2 text-[11px] text-slate-400 font-medium">
                            <span class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-blue-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-blue-600"></span>
                            </span>
                            <span>Menunggu penyedia memindai QR...</span>
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div>

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    if (typeof QRCode === 'undefined') {
        document.write('<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"><\/script>');
    }
</script>
@endpush
@endsection
