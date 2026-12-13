<?php

namespace Database\Seeders;

use App\Models\QuranPage;
use App\Services\QuranCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class QuranPagesSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = app(QuranCatalog::class);

        DB::transaction(function () use ($catalog) {
            foreach ($catalog->pages() as $page => $range) {
                $pathOrder = null;
                for ($gid = $range['from_gid']; $gid <= $range['to_gid']; $gid++) {
                    $index = $catalog->pathIndexOfGid($gid);
                    $pathOrder = $pathOrder === null ? $index : min($pathOrder, $index);
                }

                QuranPage::updateOrCreate(
                    ['page_number' => $page],
                    [
                        'juz_number' => $range['juz_from'],
                        'start_surah_number' => $range['from_surah_number'],
                        'start_surah' => $range['from_surah'],
                        'start_ayah' => $range['from_ayah'],
                        'end_surah_number' => $range['to_surah_number'],
                        'end_surah' => $range['to_surah'],
                        'end_ayah' => $range['to_ayah'],
                        'path_order' => $pathOrder,
                    ]
                );
            }
        });

        $this->command?->info('تمت إضافة صفحات المصحف (604 صفحة) إلى جدول quran_pages.');
    }
}
