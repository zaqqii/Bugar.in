<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Daftarkan Komunitas via Google — Bugar.in</title>
    <meta name="description" content="Lengkapi informasi klub olahraga kamu untuk membuka portal penyelenggara komunitas di Bugar.in.">

    @vite(['resources/css/app.css', 'resources/css/auth-penyedia-komunitas.css', 'resources/js/app.js'])
    <style>
        html, body {
            min-height: 100%;
            margin: 0;
            padding: 0;
        }
        @media (min-height: 500px) {
            html, body {
                height: 100%;
                overflow: hidden;
            }
        }
        .google-host-wrapper {
            height: 100vh;
            min-height: 100vh;
            background: linear-gradient(135deg, #f0fdfa 0%, #f8fafc 55%, #eff6ff 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 1.5rem 1rem;
            box-sizing: border-box;
            font-family: 'Plus Jakarta Sans', sans-serif;
            overflow: hidden;
        }
        .google-host-card {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 12px 32px rgba(0, 154, 173, 0.08);
            border: 1px solid #cffafe;
            max-width: 580px;
            width: 100%;
            max-height: calc(100vh - 3rem);
            overflow-y: auto;
            overscroll-behavior: contain;
            padding: 2.25rem 2rem 2.25rem 2.25rem;
            box-sizing: border-box;
        }
        /* Custom sleek scrollbar near the host card */
        .google-host-card::-webkit-scrollbar {
            width: 6px;
        }
        .google-host-card::-webkit-scrollbar-track {
            background: #f0fdfa;
            border-radius: 999px;
            margin: 14px 0;
        }
        .google-host-card::-webkit-scrollbar-thumb {
            background: #67e8f9;
            border-radius: 999px;
        }
        .google-host-card::-webkit-scrollbar-thumb:hover {
            background: #009aad;
        }
        .google-host-card {
            scrollbar-width: thin;
            scrollbar-color: #67e8f9 #f0fdfa;
        }
        @media (max-width: 640px) {
            html, body {
                height: auto;
                min-height: 100%;
                overflow-x: hidden;
                overflow-y: auto;
            }
            .google-host-wrapper {
                height: auto;
                min-height: 100vh;
                overflow: visible;
                padding: 1.25rem 0.75rem;
                justify-content: flex-start;
            }
            .google-host-card {
                max-height: none;
                overflow-y: visible;
                padding: 1.5rem 1.25rem;
            }
        }
        .google-host-verified-box {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            border-radius: 14px;
            margin-bottom: 1.5rem;
        }
        .google-host-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 2px solid #009aad;
            object-fit: cover;
        }
        .google-host-avatar-fallback {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #00bcd0, #009aad);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.25rem;
        }
        .google-host-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.72rem;
            font-weight: 700;
            color: #0e7490;
            background: #cffafe;
            padding: 0.2rem 0.5rem;
            border-radius: 999px;
            margin-top: 0.25rem;
        }
    </style>
</head>
<body class="auth-host-body">

<div class="google-host-wrapper" x-data="{
    isSubmitting: false,
    cities: @js($indonesiaCities ?? []),
    selectedCity: @js(old('kota', '')),
    cityQuery: @js(old('kota', '')),
    cityDropdownOpen: false,
    cityHighlightIndex: 0,
    whatsapp: @js(preg_replace('/\D+/', '', old('whatsapp', ''))),
    get filteredCitiesList() {
        const q = this.cityQuery.trim().toLowerCase();
        if (!q) return this.cities;
        const starts = [];
        const contains = [];
        for (let i = 0; i < this.cities.length; i++) {
            const c = this.cities[i];
            const low = c.toLowerCase();
            if (low.startsWith(q)) starts.push(c);
            else if (low.includes(q)) contains.push(c);
        }
        return starts.concat(contains);
    },
    get filteredCitiesCount() {
        return this.filteredCitiesList.length;
    },
    get filteredCities() {
        return this.filteredCitiesList.slice(0, 40);
    },
    openCityDropdown() {
        this.cityDropdownOpen = true;
        this.cityHighlightIndex = 0;
    },
    closeCityDropdown() {
        this.cityDropdownOpen = false;
        const q = this.cityQuery.trim().toLowerCase();
        if (q && !this.selectedCity) {
            const exact = this.cities.find(c => c.toLowerCase() === q);
            if (exact) {
                this.selectedCity = exact;
                this.cityQuery = exact;
            }
        }
    },
    onCityInput() {
        this.cityDropdownOpen = true;
        this.cityHighlightIndex = 0;
        const q = this.cityQuery.trim().toLowerCase();
        if (!this.selectedCity || this.selectedCity.toLowerCase() !== q) {
            const exact = this.cities.find(c => c.toLowerCase() === q);
            this.selectedCity = exact || '';
            if (exact) this.cityQuery = exact;
        }
    },
    selectCity(city) {
        this.selectedCity = city;
        this.cityQuery = city;
        this.cityDropdownOpen = false;
    },
    clearSelectedCity() {
        this.selectedCity = '';
        this.cityQuery = '';
        this.cityDropdownOpen = true;
        this.cityHighlightIndex = 0;
        this.$nextTick(() => {
            document.getElementById('comp-kota')?.focus();
        });
    },
    moveCityHighlight(step) {
        if (!this.cityDropdownOpen) {
            this.openCityDropdown();
            return;
        }
        const len = this.filteredCities.length;
        if (len === 0) return;
        this.cityHighlightIndex = (this.cityHighlightIndex + step + len) % len;
    },
    selectHighlightedCity() {
        if (!this.cityDropdownOpen) return;
        const item = this.filteredCities[this.cityHighlightIndex];
        if (item) this.selectCity(item);
    },
    splitCityLabel(label) {
        const idx = label.indexOf(', ');
        if (idx === -1) return { name: label, province: '' };
        return {
            name: label.slice(0, idx),
            province: label.slice(idx + 2),
        };
    }
}">
    <div class="google-host-card">

        {{-- Header Brand Host --}}
        <div style="display: flex; align-items: center; justify-content: center; gap: 0.625rem; margin-bottom: 1.5rem;">
            <div class="auth-host-brand-icon" style="background:#ffffff; border:1px solid #e2e8f0; padding:4px;">
                <img src="{{ asset('images/brand/logo.png') }}" alt="Bugar.in" style="width:100%; height:100%; object-fit:contain; display:block;">
            </div>
            <div>
                <span class="auth-host-brand-name" style="font-size: 1.35rem;">Bugar.in</span>
                <span style="display: block; font-size: 0.75rem; color: #009aad; font-weight: 700; text-transform: uppercase;">Portal Host Komunitas</span>
            </div>
        </div>

        <h1 class="auth-host-form-title" style="text-align: center; font-size: 1.4rem; margin-bottom: 0.5rem;">
            Daftarkan <span class="auth-host-form-title--accent">Klub Komunitasmu</span>
        </h1>
        <p class="auth-host-form-desc" style="text-align: center; margin-bottom: 1.5rem;">
            Akun Google kamu telah terverifikasi sebagai Host. Lengkapi detail komunitas untuk membuka portal jadwal & tiket.
        </p>

        {{-- Box Akun Google Host Terverifikasi --}}
        <div class="google-host-verified-box">
            @if(!empty($googleData['avatar']))
                <img src="{{ $googleData['avatar'] }}"
                     alt="{{ $googleData['name'] }}"
                     referrerpolicy="no-referrer"
                     class="google-host-avatar"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <div class="google-host-avatar-fallback" style="display: none;">{{ strtoupper(substr($googleData['name'] ?? 'H', 0, 1)) }}</div>
            @else
                <div class="google-host-avatar-fallback">{{ strtoupper(substr($googleData['name'] ?? 'H', 0, 1)) }}</div>
            @endif
            <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 700; color: #0f172a; font-size: 0.95rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    {{ $googleData['name'] }} (Host)
                </div>
                <div style="font-size: 0.8rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    {{ $googleData['email'] }}
                </div>
                <span class="google-host-badge">
                    <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    Host Resmi Terverifikasi Google
                </span>
            </div>
        </div>

        {{-- Error alert --}}
        @if($errors->any())
            <div class="auth-host-alert-error" role="alert" style="margin-bottom: 1.25rem;">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <p>{{ $errors->first() }}</p>
            </div>
        @endif

        {{-- Form Pelengkap Komunitas --}}
        <form method="POST" action="{{ route('auth.penyedia-komunitas.google-complete.post') }}" @submit="isSubmitting = true">
            @csrf

            <div class="auth-host-field-grid">

                {{-- Nama Komunitas --}}
                <div class="auth-host-field-grid--full">
                    <label class="auth-host-label" for="comp-nama-komunitas">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        Nama Komunitas / Klub Olahraga
                    </label>
                    <input
                        id="comp-nama-komunitas"
                        name="nama_komunitas"
                        type="text"
                        class="auth-host-input {{ $errors->has('nama_komunitas') ? 'is-error' : '' }}"
                        placeholder="Eks: Jakarta Sunday Runners"
                        value="{{ old('nama_komunitas') }}"
                        required>
                </div>

                {{-- Cabang Olahraga --}}
                <div>
                    <label class="auth-host-label" for="comp-sport-category">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"/>
                        </svg>
                        Cabang Olahraga Utama
                    </label>
                    <select
                        id="comp-sport-category"
                        name="sport_category"
                        class="auth-host-select {{ $errors->has('sport_category') ? 'is-error' : '' }}"
                        required>
                        <option value="" disabled {{ old('sport_category') ? '' : 'selected' }}>Pilih Cabor</option>
                        @foreach($sportCategories as $key => $label)
                            <option value="{{ $key }}" {{ old('sport_category') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Kota / Wilayah Basecamp (Searchable 514 Kota/Kabupaten Indonesia) --}}
                <div>
                    <label class="auth-host-label" for="comp-kota">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        Kota / Wilayah Basecamp
                    </label>
                    <div class="auth-host-city-wrap" @click.outside="closeCityDropdown()">
                        <input type="hidden" name="kota" :value="selectedCity">
                        <input
                            id="comp-kota"
                            type="text"
                            x-model="cityQuery"
                            class="auth-host-input auth-host-input--pad-right {{ $errors->has('kota') ? 'is-error' : '' }}"
                            placeholder="Cari kota / kabupaten (514 wilayah)..."
                            autocomplete="off"
                            role="combobox"
                            :aria-expanded="cityDropdownOpen"
                            aria-autocomplete="list"
                            @focus="openCityDropdown()"
                            @input="onCityInput()"
                            @keydown.arrow-down.prevent="moveCityHighlight(1)"
                            @keydown.arrow-up.prevent="moveCityHighlight(-1)"
                            @keydown.enter.prevent="selectHighlightedCity()"
                            @keydown.escape="closeCityDropdown()"
                            required>

                        <button
                            type="button"
                            class="auth-host-city-action"
                            x-show="cityQuery.trim().length > 0"
                            x-cloak
                            @click="clearSelectedCity()"
                            aria-label="Hapus pilihan kota">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>

                        <span class="auth-host-city-chevron" x-show="cityQuery.trim().length === 0" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </span>

                        <div class="auth-host-city-dropdown" x-show="cityDropdownOpen" x-cloak role="listbox">
                            <div class="auth-host-city-meta"
                                 x-text="cityQuery.trim() ? ('Ditemukan ' + filteredCitiesCount + ' wilayah (pilih salah satu)') : 'Ketik nama kota, kabupaten, atau provinsi (514 wilayah)'"></div>

                            <template x-for="(item, idx) in filteredCities" :key="item">
                                <button
                                    type="button"
                                    class="auth-host-city-option"
                                    :class="{
                                        'is-highlighted': idx === cityHighlightIndex,
                                        'is-selected': selectedCity === item
                                    }"
                                    @mousedown.prevent="selectCity(item)"
                                    @mouseenter="cityHighlightIndex = idx"
                                    role="option"
                                    :aria-selected="selectedCity === item">
                                    <span class="auth-host-city-option-text">
                                        <span class="auth-host-city-name" x-text="splitCityLabel(item).name"></span>
                                        <span class="auth-host-city-prov" x-text="splitCityLabel(item).province"></span>
                                    </span>
                                    <svg x-show="selectedCity === item" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                </button>
                            </template>

                            <div class="auth-host-city-empty" x-show="filteredCities.length === 0">
                                Wilayah tidak ditemukan. Coba kata kunci lain (mis. Bandung, Sleman, Jawa Timur).
                            </div>
                        </div>
                    </div>
                </div>

                {{-- WhatsApp Host --}}
                <div class="auth-host-field-grid--full">
                    <label class="auth-host-label" for="comp-whatsapp">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                        Nomor WhatsApp Host / Penanggung Jawab
                    </label>
                    <input
                        id="comp-whatsapp"
                        name="whatsapp"
                        type="tel"
                        inputmode="numeric"
                        minlength="9"
                        maxlength="13"
                        pattern="[0-9]{9,13}"
                        x-model="whatsapp"
                        @input="whatsapp = whatsapp.replace(/\D/g, '').slice(0, 13)"
                        class="auth-host-input {{ $errors->has('whatsapp') ? 'is-error' : '' }}"
                        placeholder="081234567890"
                        required>
                    <p style="font-size: 0.72rem; color: #64748b; margin-top: 0.35rem; margin-bottom: 0;">Hanya angka, minimal 9 dan maksimal 13 digit (contoh: 081234567890).</p>
                </div>

            </div>

            {{-- Pakta Integritas Checkbox --}}
            <div class="auth-host-checkbox-row mt-4">
                <input
                    id="comp-terms"
                    name="terms"
                    type="checkbox"
                    class="auth-host-checkbox"
                    value="1"
                    required
                    checked>
                <label class="auth-host-checkbox-label" for="comp-terms">
                    Saya menyatakan komunitas ini beroperasi aktif dan menyetujui
                    <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener noreferrer">Pakta Integritas Olahraga Bugar.in</a>
                    serta <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener noreferrer">Kebijakan Privasi Penyelenggara</a>.
                </label>
            </div>

            {{-- Submit CTA --}}
            <button
                type="submit"
                class="auth-host-btn-submit"
                :disabled="isSubmitting"
                :class="{ 'is-disabled': isSubmitting }">
                <span x-text="isSubmitting ? 'Mengaktifkan Komunitas...' : 'Aktifkan Komunitas & Buka Portal'">Aktifkan Komunitas &amp; Buka Portal</span>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                </svg>
            </button>
        </form>

    </div>
</div>

</body>
</html>
