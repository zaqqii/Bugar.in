<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * LevelBadgeTest
 *
 * Tes ini TIDAK memakai RefreshDatabase dan TIDAK menyentuh database.
 * Komponen dirender menggunakan view()->make() dengan array $progress
 * yang dibangun dari UserLevelService menggunakan User yang belum disimpan
 * (new User()), atau dari array literal sebagai fallback.
 *
 * Prasyarat: DB_CONNECTION=sqlite, DB_DATABASE=:memory: (phpunit.xml).
 */
class LevelBadgeTest extends TestCase
{
    // Tidak ada RefreshDatabase — tes ini sepenuhnya murni dari database.
    // makeProgress() membangun array $progress secara manual agar tidak menyentuh DB,
    // karena UserLevelService::progress() memanggil $user->streaks()->max() yang butuh tabel DB.
    // Logika level murni dari config('points.levels') dan total_points, sehingga aman direplikasi di sini.

    /**
     * Helper: membuat array $progress secara murni dari config dan total_points,
     * tanpa menyentuh database (tidak ada query ke tabel streaks).
     * Ini menghindari error "no such table: streaks" pada SQLite :memory: tanpa RefreshDatabase.
     */
    private function makeProgress(int $totalPoints): array
    {
        $levelsConfig = config('points.levels', [
            1 => ['name' => 'Pemula',      'min_points' => 0,    'max_points' => 199],
            2 => ['name' => 'Aktif',       'min_points' => 200,  'max_points' => 499],
            3 => ['name' => 'Konsisten',   'min_points' => 500,  'max_points' => 999],
            4 => ['name' => 'Berkembang',  'min_points' => 1000, 'max_points' => 1999],
            5 => ['name' => 'All-Rounder', 'min_points' => 2000, 'max_points' => null],
        ]);

        $maxConfigLevel = count($levelsConfig);
        $currentLevel   = 1;

        for ($lvl = $maxConfigLevel; $lvl >= 1; $lvl--) {
            if (isset($levelsConfig[$lvl]) && $totalPoints >= $levelsConfig[$lvl]['min_points']) {
                $currentLevel = $lvl;
                break;
            }
        }

        $currentConfig = $levelsConfig[$currentLevel];
        $name          = $currentConfig['name'];
        $minPoints     = (int) $currentConfig['min_points'];
        $maxPoints     = $currentConfig['max_points'] !== null ? (int) $currentConfig['max_points'] : null;
        $isMax         = ($maxPoints === null || $currentLevel >= $maxConfigLevel);
        $nextLevel     = $isMax ? null : ($currentLevel + 1);

        if ($isMax) {
            $progressPoints    = $totalPoints - $minPoints;
            $pointsToNext      = 0;
            $progressPercentage= 100;
        } else {
            $nextMin           = (int) $levelsConfig[$nextLevel]['min_points'];
            $pointsToNext      = max(0, $nextMin - $totalPoints);
            $levelSpan         = max(1, $nextMin - $minPoints);
            $progressPoints    = max(0, $totalPoints - $minPoints);
            $progressPercentage= min(100, (int) floor(($progressPoints / $levelSpan) * 100));
        }

        return [
            'level'                        => $currentLevel,
            'name'                         => $name,
            'nama'                         => $name,
            'min_points'                   => $minPoints,
            'batas_bawah'                  => $minPoints,
            'next_level'                   => $nextLevel,
            'level_berikutnya'             => $nextLevel,
            'points_to_next'               => $pointsToNext,
            'poin_menuju_level_berikutnya' => $pointsToNext,
            'progress_percentage'          => $progressPercentage,
            'persen_progres'               => $progressPercentage,
            'is_max'                       => $isMax,
            'total_points'                 => $totalPoints,
            'score'                        => $totalPoints,
            'streak_score'                 => 0,
            'longest_streak'               => 0,
            'progress_points'              => $progressPoints,
            'points_to_next_level'         => $pointsToNext,
        ];
    }

    /**
     * Helper: render komponen dengan array progress.
     */
    private function renderComponent(array $progress, string $size = 'full'): string
    {
        return view('components.user.level-badge', [
            'progress' => $progress,
            'size'     => $size,
        ])->render();
    }

    /**
     * 1. total 0 → Level 1, nama "Pemula", dan ada teks poin menuju Level 2.
     */
    public function test_total_zero_shows_level_1_pemula_and_points_to_next(): void
    {
        $progress = $this->makeProgress(0);
        $html     = $this->renderComponent($progress);

        $this->assertStringContainsString('Level 1', $html, 'Harus tampil Level 1');
        $this->assertStringContainsString('Pemula', $html, 'Harus tampil nama Pemula');
        $this->assertStringContainsString('poin lagi menuju Level 2', $html, 'Harus tampil poin menuju Level 2');
        $this->assertStringNotContainsString('Kamu sudah di level tertinggi', $html, 'Tidak boleh tampil pesan level maksimum');
    }

    /**
     * 2a. total 199 → Level 1; total 200 → Level 2.
     */
    public function test_boundary_199_is_level_1_and_200_is_level_2(): void
    {
        $progress199 = $this->makeProgress(199);
        $html199     = $this->renderComponent($progress199);
        $this->assertStringContainsString('Level 1', $html199, '199 poin harus berada di Level 1');
        $this->assertStringContainsString('Pemula', $html199);

        $progress200 = $this->makeProgress(200);
        $html200     = $this->renderComponent($progress200);
        $this->assertStringContainsString('Level 2', $html200, '200 poin harus naik ke Level 2');
        $this->assertStringContainsString('Aktif', $html200);
    }

    /**
     * 2b. Batas level lainnya: 499→L2, 500→L3, 999→L3, 1000→L4, 1999→L4, 2000→L5.
     */
    public function test_all_level_boundaries_are_correct(): void
    {
        $boundaries = [
            499  => ['level' => 2, 'name' => 'Aktif'],
            500  => ['level' => 3, 'name' => 'Konsisten'],
            999  => ['level' => 3, 'name' => 'Konsisten'],
            1000 => ['level' => 4, 'name' => 'Berkembang'],
            1999 => ['level' => 4, 'name' => 'Berkembang'],
            2000 => ['level' => 5, 'name' => 'All-Rounder'],
        ];

        foreach ($boundaries as $points => $expected) {
            $progress = $this->makeProgress($points);
            $html     = $this->renderComponent($progress);
            $this->assertStringContainsString('Level ' . $expected['level'], $html, "{$points} poin harus di Level {$expected['level']}");
            $this->assertStringContainsString($expected['name'], $html, "{$points} poin harus tampil nama '{$expected['name']}'");
        }
    }

    /**
     * 3. Level 5 (is_max=true): tampil penanda level maksimum, TIDAK tampil "poin lagi menuju".
     */
    public function test_level_5_shows_max_indicator_and_no_points_to_next(): void
    {
        $progress = $this->makeProgress(2000);
        $html     = $this->renderComponent($progress);

        $this->assertStringContainsString('Level 5', $html, 'Harus tampil Level 5');
        $this->assertStringContainsString('All-Rounder', $html, 'Harus tampil nama All-Rounder');
        $this->assertStringContainsString('Level maksimum', $html, 'Harus tampil penanda Level maksimum');
        $this->assertStringContainsString('Kamu sudah di level tertinggi', $html, 'Harus tampil teks level tertinggi');
        $this->assertStringNotContainsString('poin lagi menuju', $html, 'TIDAK boleh tampil teks poin menuju level berikutnya');
    }

    /**
     * 4. Output tidak memuat kata "skor bonus" maupun "streak".
     */
    public function test_output_has_no_streak_or_bonus_text(): void
    {
        foreach ([0, 100, 500, 2000, 5000] as $points) {
            $progress = $this->makeProgress($points);
            $html     = $this->renderComponent($progress);

            $this->assertStringNotContainsString('skor bonus', $html, "{$points} poin: tidak boleh ada teks 'skor bonus'");
            $this->assertStringNotContainsString('streak', strtolower($html), "{$points} poin: tidak boleh ada teks 'streak'");
        }
    }

    /**
     * 5. Kunci hilang atau nilai null tidak menimbulkan exception — fallback aman.
     */
    public function test_missing_or_null_keys_do_not_throw_exception(): void
    {
        // Kasus: array kosong
        $html = $this->renderComponent([]);
        $this->assertStringContainsString('Level 1', $html, 'Array kosong harus fallback ke Level 1');
        $this->assertStringContainsString('Pemula', $html, 'Array kosong harus fallback ke Pemula');

        // Kasus: kunci null
        $html2 = $this->renderComponent([
            'level'               => null,
            'name'                => null,
            'total_points'        => null,
            'progress_percentage' => null,
            'is_max'              => null,
            'points_to_next'      => null,
            'next_level'          => null,
        ]);
        $this->assertStringContainsString('Level 1', $html2, 'Kunci null harus fallback ke Level 1');

        // Kasus: kunci tak terduga (tidak error)
        $html3 = $this->renderComponent(['unknown_key' => 'value']);
        $this->assertIsString($html3, 'Kunci tak terduga tidak boleh menimbulkan exception');
    }

    /**
     * 6. Lebar bar sesuai progress_percentage (periksa style="width: X%").
     */
    public function test_progress_bar_width_matches_progress_percentage(): void
    {
        // Poin tepat di tengah Level 2 (200–499): 200 poin → 0%, 349 poin ≈ 50%, 499 poin ≈ 99%
        $cases = [
            ['points' => 0,    'expect_pct' => 0],
            ['points' => 2000, 'expect_pct' => 100], // is_max → 100%
        ];

        foreach ($cases as $case) {
            $progress = $this->makeProgress($case['points']);
            $pct      = $progress['progress_percentage'];
            $html     = $this->renderComponent($progress);

            $this->assertStringContainsString(
                'width: ' . $pct . '%',
                $html,
                "Bar harus memiliki width: {$pct}% untuk {$case['points']} poin"
            );
        }

        // Tambahan: nilai non-nol di tengah level
        $progress349 = $this->makeProgress(349);
        $html349     = $this->renderComponent($progress349);
        $pct349      = $progress349['progress_percentage'];
        $this->assertGreaterThan(0, $pct349, 'Progress 349 poin harus > 0%');
        $this->assertStringContainsString('width: ' . $pct349 . '%', $html349);
    }

    /**
     * 7. Variant compact juga menampilkan badge level dan teks poin dengan benar.
     */
    public function test_compact_variant_renders_correctly(): void
    {
        $progress = $this->makeProgress(500);
        $html     = $this->renderComponent($progress, 'compact');

        $this->assertStringContainsString('Level 3', $html);
        $this->assertStringContainsString('Konsisten', $html);
        $this->assertStringContainsString('Poin Gerak', $html);
        $this->assertStringNotContainsString('skor bonus', $html);
        $this->assertStringNotContainsString('streak', strtolower($html));
    }

    /**
     * 8. Level 5 pada variant compact juga tampil level maksimum.
     */
    public function test_compact_level_5_shows_max_indicator(): void
    {
        $progress = $this->makeProgress(5000);
        $html     = $this->renderComponent($progress, 'compact');

        $this->assertStringContainsString('Level 5', $html);
        $this->assertStringContainsString('level tertinggi', strtolower($html));
        $this->assertStringNotContainsString('poin lagi menuju', $html);
    }
}
