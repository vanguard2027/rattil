<?php

namespace Tests\Unit;

use App\Services\QuranCatalog;
use Tests\TestCase;

class QuranCatalogTest extends TestCase
{
    private QuranCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = app(QuranCatalog::class);
    }

    public function test_catalog_has_604_contiguous_pages_covering_all_ayahs(): void
    {
        $this->assertSame(604, $this->catalog->totalPages());
        $this->assertSame(6236, $this->catalog->totalAyahs());
        $previousTo = 0;
        foreach ($this->catalog->pages() as $page => $range) {
            $this->assertSame($page, $range['page']);
            $this->assertSame($previousTo + 1, $range['from_gid'], "Gap before page {$page}");
            $previousTo = $range['to_gid'];
        }
        $this->assertSame(6236, $previousTo);
    }

    public function test_known_page_and_juz_positions(): void
    {
        // Al-Fatiha opens page 1; An-Naba opens Juz 30 on page 582; An-Nas is on page 604.
        $this->assertSame(1, $this->catalog->pageOf(1, 1));
        $this->assertSame(582, $this->catalog->pageOf(78, 1));
        $this->assertSame(30, $this->catalog->juzOf(78, 1));
        $this->assertSame(604, $this->catalog->pageOf(114, 1));
        $this->assertSame(30, $this->catalog->juzOf(114, 6));

        // Juz 27 starts mid-surah at 51:31; Juz 28 starts at 58:1 (Qad Sami' Allah).
        $this->assertSame(26, $this->catalog->juzOf(51, 30));
        $this->assertSame(27, $this->catalog->juzOf(51, 31));
        $this->assertSame(28, $this->catalog->juzOf(58, 1));

        // Multi-ayah-per-page and boundary pages (verified against the 604-page dataset).
        $this->assertSame(42, $this->catalog->pageOf(2, 255));
        $this->assertSame(521, $this->catalog->pageOf(51, 30));
        $this->assertSame(522, $this->catalog->pageOf(51, 31));
    }

    public function test_reverse_path_starts_at_an_nas_and_completes_juz_30_first(): void
    {
        $start = $this->catalog->position(114, 1);
        $this->assertSame(0, $start['path_index']);
        $this->assertSame(604, $start['page']);

        // Surahs descend within the path: Al-Ikhlas comes right after An-Nas + Al-Falaq.
        $this->assertSame(11, $this->catalog->pathIndexOfGid($this->catalog->gid(112, 1)));

        // Last ayah of Juz 30 is 78:40; the next path ayah is 77:1 (first of Juz 29 descending).
        $juz30EndIndex = $this->catalog->pathIndexOfGid($this->catalog->gid(78, 40));
        $next = $this->catalog->positionFromGid($this->catalog->gidAtPathIndex($juz30EndIndex + 1));
        $this->assertSame(77, $next['surah_number']);
        $this->assertSame(1, $next['ayah']);
        $this->assertSame(29, $next['juz']);

        // Al-Fatiha is the last surah of the path: 1:1 at 6229, 1:7 is the final ayah.
        $this->assertSame(6229, $this->catalog->pathIndexOfGid($this->catalog->gid(1, 1)));
        $this->assertSame($this->catalog->gid(1, 7), $this->catalog->gidAtPathIndex(6235));
    }

    public function test_reverse_path_is_not_mushaf_page_order(): void
    {
        // After finishing page 604 in path order, the path continues on page 603
        // (surah 111), i.e. page numbers go down in the reverse path.
        $afterIkhlas = $this->catalog->positionFromGid(
            $this->catalog->gidAtPathIndex($this->catalog->pathIndexOfGid($this->catalog->gid(112, 4)) + 1)
        );
        $this->assertSame(111, $afterIkhlas['surah_number']);
        $this->assertSame(603, $afterIkhlas['page']);
    }

    public function test_surah_name_resolution(): void
    {
        $this->assertSame(114, $this->catalog->surahNumber('الناس'));
        $this->assertSame(114, $this->catalog->surahNumber('سورة الناس'));
        $this->assertSame(1, $this->catalog->surahNumber('الفاتحة'));
        $this->assertNull($this->catalog->surahNumber('سورة غير موجودة'));
    }

    public function test_page_604_segments(): void
    {
        $this->assertSame([
            [112, 'الإخلاص', 1, 4],
            [113, 'الفلق', 1, 5],
            [114, 'الناس', 1, 6],
        ], $this->catalog->pageSurahSegments(604));
    }

    public function test_catalog_loads_pages_even_when_config_cache_misses_quran_pages(): void
    {
        config(['quran_pages' => null]);

        $catalog = new QuranCatalog();

        $this->assertSame(604, $catalog->totalPages());
        $this->assertSame(604, $catalog->pageOf(114, 1));
    }
}
