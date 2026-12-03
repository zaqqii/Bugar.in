<?php

namespace App\Support;

class IndonesiaCities
{
    /**
     * Daftar 514 kabupaten/kota yang dikelompokkan berdasarkan 38 provinsi.
     *
     * @return array<string, list<string>>
     */
    public static function byProvince(): array
    {
        return config('indonesia_cities.by_province', []);
    }

    /**
     * Daftar flat seluruh 514 kabupaten/kota Indonesia dengan format "Kota/Kab, Provinsi".
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $items = [];

        foreach (self::byProvince() as $province => $cities) {
            foreach ($cities as $city) {
                $items[] = "{$city}, {$province}";
            }
        }

        return $items;
    }
}
