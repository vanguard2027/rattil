<?php

namespace App\Services;

/**
 * Canonical Quran catalog: surahs, Madinah-mushaf pages (604), ajza, and the
 * center's reverse memorization path.
 *
 * Data sources (verified at build time, embedded in config files):
 *  - Surah ayah counts: config/quran.php (pre-existing project data).
 *  - Page segments: config/quran_pages.php — ayah-to-page assignment checked
 *    against AlQuran Cloud (Tanzil data): 604 contiguous pages covering all
 *    6,236 ayahs exactly once.
 *  - Juz boundaries below cross-checked against the same source.
 *
 * Memorization path (center rule): ajza in descending order (30 → 1); within
 * each juz, surahs in descending order; within a surah, ayahs ascending.
 * So the path starts at An-Nas (114:1), completes Juz 30 at An-Naba (78:40),
 * then continues with Juz 29, 28, ... This order is independent from the
 * mushaf page order: the next path ayah is NOT necessarily on the next page.
 */
class QuranCatalog
{
    /** @var array<int, array{0:int,1:int}> [surahNumber, ayah] first ayah of each juz 1..30. */
    public const JUZ_STARTS = [
        [1, 1], [2, 142], [2, 253], [3, 93], [4, 24], [4, 148], [5, 82], [6, 111], [7, 88], [8, 41],
        [9, 93], [11, 6], [12, 53], [15, 1], [17, 1], [18, 75], [21, 1], [23, 1], [25, 21], [27, 56],
        [29, 46], [33, 31], [36, 28], [39, 32], [41, 47], [46, 1], [51, 31], [58, 1], [67, 1], [78, 1],
    ];

    /** @var list<string> */
    private array $surahNames;

    /** @var list<int> */
    private array $surahAyahCounts;

    /** @var array<int,int> surah number => gid offset (ayaths before this surah). */
    private array $surahOffsets = [];

    /** @var array<int, array{0:int,1:int,2:int,3:int}> page => [fromSurah, fromAyah, toSurah, toAyah]. */
    private array $pageSegments;

    /** @var array<int,int>|null gid => page number. */
    private ?array $pageByGid = null;

    /** @var array<int,int>|null gid => path index. */
    private ?array $pathIndexByGid = null;

    /** @var list<int>|null path index => gid. */
    private ?array $gidByPathIndex = null;

    public function __construct()
    {
        $surahs = config('quran.surahs');
        $this->surahNames = array_keys($surahs);
        $this->surahAyahCounts = array_values($surahs);

        $offset = 0;
        foreach ($this->surahAyahCounts as $i => $count) {
            $this->surahOffsets[$i + 1] = $offset;
            $offset += $count;
        }

        $segments = config('quran_pages');
        if (! is_array($segments)) {
            // Fallback for stale config cache on shared hosts: read the file directly.
            $path = base_path('config/quran_pages.php');
            $segments = file_exists($path) ? require $path : [];
        }
        $this->pageSegments = is_array($segments) ? $segments : [];
    }

    /** @return list<string> */
    public function surahNames(): array
    {
        return $this->surahNames;
    }

    public function surahName(int $surahNumber): ?string
    {
        return $this->surahNames[$surahNumber - 1] ?? null;
    }

    /**
     * Resolve a stored surah name (with or without the "سورة " prefix) to its
     * mushaf number, or null when unknown.
     */
    public function surahNumber(string $name): ?int
    {
        $name = trim($name);
        $name = preg_replace('/^سورة\s+/u', '', $name) ?? $name;
        $position = array_search(trim($name), $this->surahNames, true);

        return $position === false ? null : $position + 1;
    }

    public function ayahCount(int $surahNumber): ?int
    {
        return $this->surahAyahCounts[$surahNumber - 1] ?? null;
    }

    public function isValidAyah(int $surahNumber, int $ayah): bool
    {
        $count = $this->ayahCount($surahNumber);

        return $count !== null && $ayah >= 1 && $ayah <= $count;
    }

    public function totalAyahs(): int
    {
        return (int) array_sum($this->surahAyahCounts);
    }

    public function totalPages(): int
    {
        return count($this->pageSegments);
    }

    /** Global mushaf-order ayah id (1..6236). */
    public function gid(int $surahNumber, int $ayah): int
    {
        return ($this->surahOffsets[$surahNumber] ?? 0) + $ayah;
    }

    /** @return array{0:int,1:int}|null [surahNumber, ayah] for a gid. */
    public function surahAyahFromGid(int $gid): ?array
    {
        if ($gid < 1 || $gid > $this->totalAyahs()) {
            return null;
        }
        foreach ($this->surahOffsets as $surahNumber => $offset) {
            $count = $this->surahAyahCounts[$surahNumber - 1];
            if ($gid > $offset && $gid <= $offset + $count) {
                return [$surahNumber, $gid - $offset];
            }
        }

        return null;
    }

    public function pageOfGid(int $gid): ?int
    {
        $this->buildPageIndex();

        return $this->pageByGid[$gid] ?? null;
    }

    public function pageOf(int $surahNumber, int $ayah): ?int
    {
        return $this->pageOfGid($this->gid($surahNumber, $ayah));
    }

    public function juzOfGid(int $gid): ?int
    {
        $juz = null;
        foreach (self::JUZ_STARTS as $i => [$surah, $ayah]) {
            if ($gid >= $this->gid($surah, $ayah)) {
                $juz = $i + 1;
            } else {
                break;
            }
        }

        return $juz;
    }

    public function juzOf(int $surahNumber, int $ayah): ?int
    {
        return $this->juzOfGid($this->gid($surahNumber, $ayah));
    }

    public function juzStartGid(int $juz): ?int
    {
        $start = self::JUZ_STARTS[$juz - 1] ?? null;

        return $start ? $this->gid($start[0], $start[1]) : null;
    }

    /**
     * Full description of one mushaf page segment.
     *
     * @return array{page:int,from_surah_number:int,from_surah:string,from_ayah:int,to_surah_number:int,to_surah:string,to_ayah:int,from_gid:int,to_gid:int,ayah_count:int,juz_from:?int,juz_to:?int}
     */
    public function pageRange(int $page): ?array
    {
        $segment = $this->pageSegments[$page] ?? null;
        if (! $segment) {
            return null;
        }
        [$fromSurah, $fromAyah, $toSurah, $toAyah] = $segment;
        $fromGid = $this->gid($fromSurah, $fromAyah);
        $toGid = $this->gid($toSurah, $toAyah);

        return [
            'page' => $page,
            'from_surah_number' => $fromSurah,
            'from_surah' => $this->surahName($fromSurah),
            'from_ayah' => $fromAyah,
            'to_surah_number' => $toSurah,
            'to_surah' => $this->surahName($toSurah),
            'to_ayah' => $toAyah,
            'from_gid' => $fromGid,
            'to_gid' => $toGid,
            'ayah_count' => $toGid - $fromGid + 1,
            'juz_from' => $this->juzOfGid($fromGid),
            'juz_to' => $this->juzOfGid($toGid),
        ];
    }

    /** @return array<int, array> page number => pageRange() */
    public function pages(): array
    {
        $pages = [];
        foreach (array_keys($this->pageSegments) as $page) {
            $pages[$page] = $this->pageRange((int) $page);
        }

        return $pages;
    }

    /**
     * Split a page segment at surah boundaries:
     * list of [surah_number, surah_name, from_ayah, to_ayah].
     *
     * @return list<array{0:int,1:string,2:int,3:int}>
     */
    public function pageSurahSegments(int $page): array
    {
        $range = $this->pageRange($page);
        if (! $range) {
            return [];
        }
        $segments = [];
        for ($surah = $range['from_surah_number']; $surah <= $range['to_surah_number']; $surah++) {
            $segments[] = [
                $surah,
                $this->surahName($surah),
                $surah === $range['from_surah_number'] ? $range['from_ayah'] : 1,
                $surah === $range['to_surah_number'] ? $range['to_ayah'] : $this->ayahCount($surah),
            ];
        }

        return $segments;
    }

    /**
     * Position (0-based) of an ayah in the reverse memorization path.
     */
    public function pathIndexOfGid(int $gid): ?int
    {
        $this->buildPathIndex();

        return $this->pathIndexByGid[$gid] ?? null;
    }

    public function gidAtPathIndex(int $index): ?int
    {
        $this->buildPathIndex();

        return $this->gidByPathIndex[$index] ?? null;
    }

    /** Gid of the first ayah of the path (An-Nas 114:1). */
    public function pathStartGid(): int
    {
        return $this->gid(114, 1);
    }

    /**
     * Rich position description for a surah/ayah pair.
     *
     * @return array{surah_number:int,surah:?string,ayah:int,gid:int,page:?int,juz:?int,path_index:?int}
     */
    public function position(int $surahNumber, int $ayah): array
    {
        $gid = $this->gid($surahNumber, $ayah);

        return [
            'surah_number' => $surahNumber,
            'surah' => $this->surahName($surahNumber),
            'ayah' => $ayah,
            'gid' => $gid,
            'page' => $this->pageOfGid($gid),
            'juz' => $this->juzOfGid($gid),
            'path_index' => $this->pathIndexOfGid($gid),
        ];
    }

    /** @return array{surah_number:int,surah:?string,ayah:int,gid:int,page:?int,juz:?int,path_index:?int}|null */
    public function positionFromGid(int $gid): ?array
    {
        $surahAyah = $this->surahAyahFromGid($gid);
        if (! $surahAyah) {
            return null;
        }

        return $this->position($surahAyah[0], $surahAyah[1]);
    }

    private function buildPageIndex(): void
    {
        if ($this->pageByGid !== null) {
            return;
        }
        $this->pageByGid = [];
        foreach ($this->pageSegments as $page => [$fromSurah, $fromAyah, $toSurah, $toAyah]) {
            $fromGid = $this->gid($fromSurah, $fromAyah);
            $toGid = $this->gid($toSurah, $toAyah);
            for ($gid = $fromGid; $gid <= $toGid; $gid++) {
                $this->pageByGid[$gid] = (int) $page;
            }
        }
    }

    private function buildPathIndex(): void
    {
        if ($this->gidByPathIndex !== null) {
            return;
        }
        $this->gidByPathIndex = [];
        $this->pathIndexByGid = [];

        $total = $this->totalAyahs();
        for ($juz = 30; $juz >= 1; $juz--) {
            $fromGid = $this->juzStartGid($juz);
            $toGid = ($juz < 30 ? $this->juzStartGid($juz + 1) - 1 : $total);
            $segment = [];
            for ($gid = $fromGid; $gid <= $toGid; $gid++) {
                $segment[] = $gid;
            }
            usort($segment, function (int $a, int $b): int {
                [$surahA, $ayahA] = $this->surahAyahFromGid($a);
                [$surahB, $ayahB] = $this->surahAyahFromGid($b);
                if ($surahA !== $surahB) {
                    return $surahB <=> $surahA;
                }

                return $ayahA <=> $ayahB;
            });
            foreach ($segment as $gid) {
                $this->pathIndexByGid[$gid] = count($this->gidByPathIndex);
                $this->gidByPathIndex[] = $gid;
            }
        }
    }
}
