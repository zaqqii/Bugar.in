@extends('layouts.app')

@section('title', 'Bugar.in — Temukan Komunitas & Event Olahraga Indonesia')
@section('description', 'Gabung ke 1.200+ komunitas lari, sepeda, basket, badminton, dan padel di sekitarmu. Ikuti event seru, lacak streak, dan raih poin kebebasan.')

@section('content')

@php
    $dynamicTags = !empty($sportCategories)
        ? $sportCategories
        : ['Lari', 'Badminton', 'Bersepeda', 'Padel', 'Basket', 'Futsal'];

    $communityFilterList = collect($popularCommunities ?? [])->map(function ($c) {
        return [
            'sport'       => (string) ($c['sport'] ?? ''),
            'location'    => (string) ($c['location'] ?? ''),
            'description' => (string) ($c['description'] ?? ''),
        ];
    })->values()->all();
@endphp

<div x-data="{
    olahraga: '',
    lokasi: '',
    level: '',
    matchesCommunity(sport, location, desc) {
        const qSport = (this.olahraga || '').toLowerCase().trim();
        const qLoc = (this.lokasi || '').toLowerCase().trim();
        const qLevel = (this.level || '').toLowerCase().trim();
        const sText = `${sport || ''} ${desc || ''}`.toLowerCase();
        const lText = (location || '').toLowerCase();

        const sportOk = !qSport || sText.includes(qSport);
        const locOk = !qLoc || lText.includes(qLoc);
        const levelOk = !qLevel || sText.includes(qLevel) || (qLevel === 'beginner' && (sText.includes('pemula') || sText.includes('beginner')));

        return sportOk && locOk && levelOk;
    },
    selectSport(val) {
        this.olahraga = val;
        const section = document.getElementById('komunitas');
        if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    },
    resetCommunityFilter() {
        this.olahraga = '';
        this.lokasi = '';
        this.level = '';
    }
}">

{{-- ============================================================
     HERO SECTION
     ============================================================ --}}
<section class="hero" aria-labelledby="hero-heading">

    {{-- Decorative blobs --}}
    <div class="hero__blob hero__blob--1" aria-hidden="true"></div>
    <div class="hero__blob hero__blob--2" aria-hidden="true"></div>

    <div class="container">
        {{-- Badge --}}
        <div class="hero__badge">
            <div class="hero__badge-dot" aria-hidden="true"></div>
            #1 Platform Komunitas Olahraga di Indonesia
        </div>

        {{-- Heading --}}
        <h1 class="hero__heading" id="hero-heading">
            Temukan Komunitas,<br>
            Olahraga Bersama,<br>
            <span class="highlight">dan Bangun Gaya Hidup Aktifmu</span>
        </h1>

        {{-- Subtext --}}
        <p class="hero__subtext">
            Gabung ke 1.200+ komunitas lari, sepeda, basket, badminton, dan padel
            di sekitarmu. Ikuti event seru, lacak streak, dan raih poin kebebasan.
        </p>

        {{-- Search Box --}}
        <form class="hero__search-box"
              @submit.prevent="
                  const section = document.getElementById('komunitas');
                  if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
              "
              role="search"
              aria-label="Cari komunitas olahraga">

            {{-- Field: Olahraga --}}
            <div class="hero__search-field">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input
                    id="hero-search-olahraga"
                    type="text"
                    x-model="olahraga"
                    placeholder="Cari olahraga (Lari, Padel, dll.)"
                    aria-label="Cari jenis olahraga">
            </div>

            <div class="hero__search-divider" aria-hidden="true"></div>

            {{-- Field: Lokasi --}}
            <div class="hero__search-field">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <input
                    id="hero-search-lokasi"
                    type="text"
                    list="landing-cities-list"
                    x-model="lokasi"
                    placeholder="Jakarta Selatan"
                    aria-label="Masukkan lokasi">
                <datalist id="landing-cities-list">
                    @foreach($cities ?? [] as $city)
                        <option value="{{ ucfirst($city) }}"></option>
                    @endforeach
                </datalist>
            </div>

            <div class="hero__search-divider" aria-hidden="true"></div>

            {{-- Select: Level --}}
            <div class="hero__search-field" style="cursor:pointer;" aria-label="Pilih level kemampuan">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h13M3 8h9m-9 4h9m5-4v12m0 0l-4-4m4 4l4-4"/>
                </svg>
                <select x-model="level" aria-label="Level kemampuan" style="border:none;outline:none;background:transparent;font-family:inherit;font-size:0.875rem;color:#64748b;width:100%;cursor:pointer;">
                    <option value="">Semua Level</option>
                    @foreach(($levels ?? ['beginner' => 'Pemula', 'intermediate' => 'Menengah', 'advanced' => 'Mahir']) as $levelKey => $levelLabel)
                        <option value="{{ $levelKey }}">{{ $levelLabel }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Search Button --}}
            <button type="submit" class="hero__search-btn" id="hero-search-btn" aria-label="Cari komunitas">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                Cari
            </button>
        </form>

        {{-- Quick Tags --}}
        <div class="hero__tags" role="list" aria-label="Filter cepat olahraga">
            @foreach($dynamicTags as $tag)
                @php
                    $cleanTag = trim(preg_replace('/[^\p{L}\p{N}\s&-]/u', '', (string) $tag));
                @endphp
                @if($cleanTag !== '')
                    <button type="button"
                            class="hero__tag"
                            role="listitem"
                            :class="{ 'active': olahraga.toLowerCase() === '{{ strtolower(addslashes($cleanTag)) }}' }"
                            @click="selectSport('{{ addslashes(ucfirst($cleanTag)) }}')"
                            aria-label="Cari {{ $cleanTag }}">
                        {{ ucfirst($cleanTag) }}
                    </button>
                @endif
            @endforeach
        </div>

        {{-- Stats Bar --}}
        <div class="hero__stats" role="region" aria-label="Statistik platform">
            <div class="hero__stat-item">
                <div class="hero__stat-number" id="counter-members">
                    {{ $stats['members'] ?? '0' }}<span>+</span>
                </div>
                <div class="hero__stat-label">Anggota Aktif</div>
            </div>
            <div class="hero__stat-item">
                <div class="hero__stat-number" id="counter-communities">
                    {{ $stats['communities'] ?? '0' }}<span>+</span>
                </div>
                <div class="hero__stat-label">Komunitas Terdaftar</div>
            </div>
            <div class="hero__stat-item">
                <div class="hero__stat-number" id="counter-events">
                    {{ $stats['events'] ?? '0' }}<span>+</span>
                </div>
                <div class="hero__stat-label">Event Bulan Ini</div>
            </div>
            <div class="hero__stat-item">
                <div class="hero__stat-number">
                    {{ $stats['rating'] ?? '4.9' }}<span>★</span>
                </div>
                <div class="hero__stat-label">Rating Pengguna</div>
            </div>
        </div>
    </div>
</section>

{{-- ============================================================
     POPULAR COMMUNITIES SECTION
     ============================================================ --}}
<section class="section communities-section" id="komunitas" aria-labelledby="communities-heading">
    <div class="container">

        {{-- Section Header --}}
        <div class="section-header">
            <div class="section-header__left">
                <div class="section-badge" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z"/>
                    </svg>
                    Jelajahi Olahraga Kesukaanmu
                </div>
                <h2 class="section-title" id="communities-heading">Komunitas Olahraga Terpopuler</h2>
                <p class="section-subtitle">Temukan ratusan komunitas aktif yang siap menyambutmu bergabung dan berolahraga bersama.</p>
            </div>
            <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
                <button type="button"
                        x-show="olahraga || lokasi || level"
                        @click="resetCommunityFilter()"
                        class="events-tab"
                        style="cursor:pointer;">
                    Reset Filter
                </button>
                <a href="{{ route('auth.selection') }}" class="section-link" aria-label="Lihat semua komunitas">
                    Lihat Semua Komunitas ({{ $stats['communities'] ?? '1,250+' }})
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>
            </div>
        </div>

        {{-- Community Cards Grid --}}
        <div class="community-grid" role="list" aria-label="Daftar komunitas terpopuler">
            @foreach($popularCommunities as $community)
                <article class="community-card"
                         role="listitem"
                         id="community-{{ $community['id'] }}"
                         x-show="matchesCommunity('{{ addslashes($community['sport'] ?? '') }}', '{{ addslashes($community['location'] ?? '') }}', '{{ addslashes($community['description'] ?? '') }}')">

                    {{-- Card Image --}}
                    <div class="community-card__image">
                        <img
                            src="{{ $community['cover'] }}"
                            alt="{{ $community['name'] }} community cover"
                            loading="lazy">
                        <span class="community-card__badge community-card__badge--{{ $community['sport_key'] }}"
                              aria-label="Kategori olahraga: {{ $community['sport'] }}">
                            {{ $community['sport'] }}
                        </span>
                        <div class="community-card__rating" aria-label="Rating {{ $community['rating'] }} bintang">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.007 5.404.433c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.433 2.082-5.006z" clip-rule="evenodd"/>
                            </svg>
                            {{ $community['rating'] }}
                        </div>
                    </div>

                    {{-- Card Body --}}
                    <div class="community-card__body">
                        <div class="community-card__meta" aria-label="Lokasi">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            {{ $community['location'] }}
                        </div>

                        <h3 class="community-card__title">{{ $community['name'] }}</h3>
                        <p class="community-card__desc">{{ $community['description'] }}</p>

                        <div class="community-card__footer">
                            <div class="community-card__stats">
                                <div class="community-card__stat" aria-label="{{ $community['members'] }} anggota">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    {{ $community['members'] }}
                                </div>
                                <div class="community-card__stat" aria-label="{{ $community['followers'] }} follower">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                                    </svg>
                                    {{ $community['followers'] }}
                                </div>
                            </div>
                            <a href="{{ route('auth.selection') }}"
                               class="community-card__join"
                               id="join-community-{{ $community['id'] }}"
                               aria-label="Bergabung dengan {{ $community['name'] }}"
                               style="text-decoration:none; display:flex; align-items:center; justify-content:center;">
                                Gabung
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Empty State saat filter tidak menemukan komunitas --}}
        <div x-data="{ items: @js($communityFilterList) }"
             x-show="(olahraga || lokasi || level) && !items.some(i => matchesCommunity(i.sport, i.location, i.description))"
             x-cloak
             style="margin-top: 1.5rem; padding: 2.25rem 1.5rem; text-align: center; background: #ffffff; border: 1px dashed #cbd5e1; border-radius: 1rem;">
            <p style="font-weight: 700; color: #0f172a; margin-bottom: 0.35rem;">
                Tidak ada komunitas yang ditemukan
            </p>
            <p style="font-size: 0.875rem; color: #64748b; margin-bottom: 1rem;">
                Tidak ada komunitas yang cocok dengan filter yang dipilih. Coba kata kunci lain atau reset filter.
            </p>
            <button type="button"
                    @click="resetCommunityFilter()"
                    class="hero__search-btn"
                    style="display: inline-flex; margin: 0 auto; cursor: pointer;">
                Reset Filter
            </button>
        </div>
    </div>
</section>

{{-- ============================================================
     EVENTS SECTION
     ============================================================ --}}
<section class="section events-section" id="events" aria-labelledby="events-heading"
         x-data="{
             activeTab: 'semua',
             matchesEventTab(period) {
                 if (this.activeTab === 'semua') return true;
                 if (this.activeTab === 'minggu') return period === 'minggu_ini' || period === 'semua';
                 if (this.activeTab === 'akhirpekan') return period === 'akhir_pekan';
                 return true;
             }
         }">
    <div class="container">

        {{-- Section Header --}}
        <div class="section-header">
            <div class="section-header__left">
                <div class="section-badge" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                        <path fill-rule="evenodd" d="M6.75 2.25A.75.75 0 017.5 3v1.5h9V3A.75.75 0 0118 3v1.5h.75a3 3 0 013 3v11.25a3 3 0 01-3 3H5.25a3 3 0 01-3-3V7.5a3 3 0 013-3H6V3a.75.75 0 01.75-.75zm13.5 9a1.5 1.5 0 00-1.5-1.5H5.25a1.5 1.5 0 00-1.5 1.5v7.5a1.5 1.5 0 001.5 1.5h13.5a1.5 1.5 0 001.5-1.5v-7.5z" clip-rule="evenodd"/>
                    </svg>
                    Acara Komunitas
                </div>
                <h2 class="section-title" id="events-heading">Event & Fun Match Terdekat</h2>
                <p class="section-subtitle">Daftar sekarang sebelum slot penuh. Ikuti event seru dari komunitas-komunitas favoritmu.</p>
            </div>

            {{-- Tab Filter --}}
            <div class="events-tabs" role="tablist" aria-label="Filter event">
                <button type="button"
                        class="events-tab"
                        :class="{ 'active': activeTab === 'semua' }"
                        @click="activeTab = 'semua'"
                        role="tab"
                        :aria-selected="activeTab === 'semua'"
                        id="tab-semua">
                    Semua
                </button>
                <button type="button"
                        class="events-tab"
                        :class="{ 'active': activeTab === 'minggu' }"
                        @click="activeTab = 'minggu'"
                        role="tab"
                        :aria-selected="activeTab === 'minggu'"
                        id="tab-minggu">
                    Minggu Ini
                </button>
                <button type="button"
                        class="events-tab"
                        :class="{ 'active': activeTab === 'akhirpekan' }"
                        @click="activeTab = 'akhirpekan'"
                        role="tab"
                        :aria-selected="activeTab === 'akhirpekan'"
                        id="tab-akhirpekan">
                    Akhir Pekan
                </button>
            </div>
        </div>

        {{-- Event Grid --}}
        <div class="event-grid" role="list" aria-label="Daftar event terdekat">
            @foreach($upcomingEvents as $event)
                @php $eventPeriod = $event['period'] ?? 'semua'; @endphp
                <article class="event-card {{ $event['featured'] ? 'event-card--featured' : '' }}"
                         role="listitem"
                         id="event-{{ $event['id'] }}"
                         x-show="matchesEventTab('{{ $eventPeriod }}')">

                    {{-- Price badge --}}
                    @if($event['fee_value'] === 0)
                        <span class="event-card__free-badge">Gratis</span>
                    @else
                        <span class="event-card__price-badge">{{ $event['fee'] }}</span>
                    @endif

                    <div class="event-card__community">{{ $event['community'] }}</div>
                    <h3 class="event-card__title">{{ $event['title'] }}</h3>

                    <div class="event-card__details">
                        <div class="event-card__detail" aria-label="Tanggal dan waktu">
                            <svg class="event-card__detail-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            {{ $event['date'] }}
                        </div>
                        <div class="event-card__detail" aria-label="Lokasi">
                            <svg class="event-card__detail-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            {{ $event['location'] }}
                        </div>
                    </div>

                    <div class="event-card__footer">
                        <div class="event-card__slots {{ $event['slots_used'] >= $event['slots_total'] * 0.8 ? 'event-card__slots--low' : '' }}"
                             aria-label="Slot pendaftaran">
                            Slot Peserta:
                            <strong>{{ $event['slots_used'] }} / {{ $event['slots_total'] }}</strong>
                        </div>
                        <a href="{{ route('auth.selection') }}"
                           class="event-card__cta"
                           id="register-event-{{ $event['id'] }}"
                           aria-label="Daftar event {{ $event['title'] }}"
                           style="text-decoration:none; display:inline-flex; align-items:center; gap:0.25rem;">
                            <span>Daftar Slot</span>
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                            </svg>
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- ============================================================
     GAMIFICATION SECTION
     ============================================================ --}}
<section class="section gamification-section" id="leaderboard" aria-labelledby="gamification-heading">
    <div class="container">
        <div class="gamification-layout">

            {{-- Left: Features --}}
            <div>
                <div class="section-badge" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z"/>
                    </svg>
                    Gamifikasi & Reward
                </div>
                <h2 class="section-title" id="gamification-heading" style="margin-bottom: 0.5rem;">
                    Gerak Lebih Banyak, Raih<br>Reward Nyata Setiap Minggu
                </h2>
                <p class="section-subtitle" style="margin-bottom: 2rem;">
                    Setiap kali kamu hadir di event komunitas, sistemmu otomatis mencatat streak istimewamu.
                    Nikmati peringkat kebebasan, dan tukarkan poin dengan voucher apresiasi & gear favoritmu.
                </p>

                <div class="gamification-features">
                    <div class="gamification-feature">
                        <div class="gamification-feature__icon gamification-feature__icon--qr" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 6.75h.75v.75h-.75v-.75zM6.75 16.5h.75v.75h-.75v-.75zM16.5 6.75h.75v.75h-.75v-.75zM13.5 13.5h.75v.75h-.75v-.75zm1.5 1.5h.75v.75h-.75v-.75zm1.5-1.5h.75v.75h-.75v-.75zm0 3h.75v.75h-.75v-.75zm1.5-1.5h.75v.75h-.75v-.75zm0 3h.75v.75h-.75v-.75zm-3 1.5h.75v.75h-.75v-.75z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="gamification-feature__title">Check-in Presesi Digital</div>
                            <p class="gamification-feature__desc">
                                Owner scan QR code unik milikmu untuk absensi cepat di lokasi. Otomatis tercatat, tidak perlu antri panjang.
                            </p>
                        </div>
                    </div>
                    <div class="gamification-feature">
                        <div class="gamification-feature__icon gamification-feature__icon--streak" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.362 5.214A8.252 8.252 0 0112 21 8.25 8.25 0 016.038 7.048 8.287 8.287 0 009 9.6a8.983 8.983 0 013.361-6.867 8.21 8.21 0 003 2.48z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 18a3.75 3.75 0 00.495-7.467 5.99 5.99 0 00-1.925 3.546 5.974 5.974 0 01-2.133-1A3.75 3.75 0 0012 18z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="gamification-feature__title">Leaderboard Aktif Komunitas</div>
                            <p class="gamification-feature__desc">
                                Pantau posisimu setiap minggu lewat leaderboard komunitas. Ajak teman masuk top 10 dan menangkan hadiah eksklusif.
                            </p>
                        </div>
                    </div>
                    <div class="gamification-feature">
                        <div class="gamification-feature__icon gamification-feature__icon--community" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0"/>
                            </svg>
                        </div>
                        <div>
                            <div class="gamification-feature__title">Kalkulator BMI Terintegrasi</div>
                            <p class="gamification-feature__desc">
                                Catat dan pantau progres BMI-mu dari waktu ke waktu. Lihat perubahan kesehatanmu seiring aktifmu berolahraga.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right: Widgets --}}
            <div class="gamification-widgets">

                {{-- Active Streak Widget --}}
                <div class="streak-widget" x-data="{ days: 7 }" role="region" aria-label="Streak aktivitas">
                    <div class="streak-widget__label">Active Streak</div>
                    <div class="streak-widget__number">
                        <div class="streak-widget__count">7</div>
                        <div class="streak-widget__unit" style="display:inline-flex; align-items:center; gap:0.35rem;">
                            <span>Hari Berturut-turut</span>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="16" height="16" aria-hidden="true">
                                <path fill-rule="evenodd" d="M12.963 2.286a.75.75 0 00-1.071-.136 9.742 9.742 0 00-3.539 6.177A7.547 7.547 0 016.648 6.61a.75.75 0 00-1.152-.082A9 9 0 1015.68 4.534a7.46 7.46 0 01-2.717-2.248zM15.75 14.25a3.75 3.75 0 01-7.313 1.172c-.628.465-1.35.81-2.137.97a.75.75 0 01-.195-1.484 4.832 4.832 0 002.31-1.268.75.75 0 011.06 0 2.25 2.25 0 003.182 0 .75.75 0 011.06 0 4.832 4.832 0 002.31 1.268.75.75 0 01-.195 1.484 6.72 6.72 0 01-2.08-.877z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                    <div class="streak-widget__dots" role="list" aria-label="Hari streak">
                        <div class="streak-dot streak-dot--active" role="listitem" aria-label="Senin - aktif">S</div>
                        <div class="streak-dot streak-dot--active" role="listitem" aria-label="Selasa - aktif">S</div>
                        <div class="streak-dot streak-dot--active" role="listitem" aria-label="Rabu - aktif">R</div>
                        <div class="streak-dot streak-dot--active" role="listitem" aria-label="Kamis - aktif">K</div>
                        <div class="streak-dot streak-dot--active" role="listitem" aria-label="Jumat - aktif">J</div>
                        <div class="streak-dot streak-dot--active" role="listitem" aria-label="Sabtu - aktif">S</div>
                        <div class="streak-dot streak-dot--today"  role="listitem" aria-label="Minggu - hari ini">M</div>
                    </div>
                    <div class="streak-widget__next">
                        Hadir besok untuk streak 8 hari! Bonus 100 poin menanti.
                    </div>
                </div>

                {{-- Points Widget --}}
                <div class="points-widget" role="region" aria-label="Total poin">
                    <div class="points-widget__header">
                        <span class="points-widget__label">Poin Terkumpul</span>
                        <span class="points-widget__period" aria-label="Periode bulan ini">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            Bulan ini
                        </span>
                    </div>
                    <div class="points-widget__total">
                        <div class="points-widget__number">2,450</div>
                        <div class="points-widget__unit">pts</div>
                    </div>
                    <div class="points-widget__change">↑ +219 poin (Okt, Jumat)</div>
                    <div class="points-widget__bar" role="progressbar" aria-valuenow="82" aria-valuemin="0" aria-valuemax="100" aria-label="Progres ke level berikutnya">
                        <div class="points-widget__bar-fill" style="width: 82%;"></div>
                    </div>
                    <div class="points-widget__progress-label">82% menuju Gold Member (3.000 pts)</div>
                </div>

                {{-- Mini Leaderboard --}}
                <div class="leaderboard-mini" role="region" aria-labelledby="leaderboard-mini-title">
                    <div class="leaderboard-mini__header">
                        <div class="leaderboard-mini__title" id="leaderboard-mini-title">Top Komunitas Teraktif Minggu Ini</div>
                        <div class="leaderboard-mini__period">Wilayah: Jabodetabek</div>
                    </div>
                    @foreach($leaderboard as $item)
                        <div class="leaderboard-item" role="listitem" aria-label="Peringkat {{ $item['rank'] }}: {{ $item['name'] }}">
                            <div class="leaderboard-item__rank leaderboard-item__rank--{{ $item['rank_key'] }}"
                                 aria-label="Peringkat {{ $item['rank'] }}">
                                {{ $item['rank'] }}
                            </div>
                            <div class="leaderboard-item__avatar"
                                 style="background: linear-gradient(135deg, #e0f7fa, #00bcd0); display:flex; align-items:center; justify-content:center; color:#0f172a;"
                                 aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172"/>
                                </svg>
                            </div>
                            <div class="leaderboard-item__info">
                                <div class="leaderboard-item__name">{{ $item['name'] }}</div>
                                <div class="leaderboard-item__meta">{{ $item['meta'] }}</div>
                            </div>
                            <div class="leaderboard-item__points" aria-label="{{ $item['points_text'] }}">
                                {{ $item['points_text'] }}
                            </div>
                        </div>
                    @endforeach

                    <div style="padding: 0.75rem 1.25rem; border-top: 1px solid var(--color-gray-100);">
                        <a href="{{ route('auth.selection') }}" class="section-link" style="font-size: 0.8125rem;" aria-label="Lihat leaderboard lengkap">
                            <span>Buka Reward Store</span>
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                            </svg>
                        </a>
                    </div>
                </div>

            </div>
        </div>
    </div>
</section>

{{-- ============================================================
     CTA SECTION
     ============================================================ --}}
<section class="section cta-section" aria-labelledby="cta-heading">
    <div class="container">
        <div class="cta-inner">
            <div>
                <div class="cta-badge" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="14" height="14" style="display:inline-block; vertical-align:-2px; margin-right:4px;">
                        <path fill-rule="evenodd" d="M9 4.5a.75.75 0 01.721.544l.813 2.846a3.75 3.75 0 002.576 2.576l2.846.813a.75.75 0 010 1.442l-2.846.813a3.75 3.75 0 00-2.576 2.576l-.813 2.846a.75.75 0 01-1.442 0l-.813-2.846a3.75 3.75 0 00-2.576-2.576l-2.846-.813a.75.75 0 010-1.442l2.846-.813A3.75 3.75 0 007.466 7.89l.813-2.846A.75.75 0 019 4.5z" clip-rule="evenodd"/>
                    </svg>
                    Untuk Kelola Komunitas
                </div>
                <h2 class="cta-title" id="cta-heading">
                    Kelola Komunitas Olahragamu<br>Tanpa Ribet
                </h2>
                <p class="cta-subtitle">
                    Gunakan fitur broadcast, generate QR otomatis, absensi di lokasi, dan broadcast
                    jadwal langsung ke anggota dalam satu dashboard praktis.
                </p>
                <div class="cta-actions">
                    <a href="{{ route('auth.selection') }}" class="btn btn--white btn--lg" id="cta-daftarkan-komunitas">
                        Daftarkan Komunitas (Gratis)
                    </a>
                    <a href="{{ route('auth.selection') }}" class="btn btn--ghost btn--lg" id="cta-pelajari-fitur" style="display:inline-flex; align-items:center; gap:0.35rem;">
                        <span>Pelajari Fitur Host</span>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                        </svg>
                    </a>
                </div>
            </div>

            <div class="cta-features">
                <div class="cta-feature-item">
                    <div class="cta-feature-icon" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3"/>
                        </svg>
                    </div>
                    <div>
                        <div class="cta-feature-text">Check-in QR di Lokasi</div>
                        <div class="cta-feature-desc">Scan QR unik anggota untuk absensi instan</div>
                    </div>
                </div>
                <div class="cta-feature-item">
                    <div class="cta-feature-icon" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="cta-feature-text">Dashboard Analitik</div>
                        <div class="cta-feature-desc">Statistik anggota, keaktifan, dan event real-time</div>
                    </div>
                </div>
                <div class="cta-feature-item">
                    <div class="cta-feature-icon" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0"/>
                        </svg>
                    </div>
                    <div>
                        <div class="cta-feature-text">Kelola Event & Turnamen</div>
                        <div class="cta-feature-desc">Buat fun match, turnamen, dan jadwal latihan</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

</div>

@endsection

@push('scripts')
<script>
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const href = this.getAttribute('href');
            if (href && href.length > 1) {
                const target = document.querySelector(href);
                if (target) {
                    e.preventDefault();
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    });
</script>
@endpush
