<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuranPage extends Model
{
    protected $primaryKey = 'page_number';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'page_number', 'juz_number', 'start_surah_number', 'start_surah', 'start_ayah',
        'end_surah_number', 'end_surah', 'end_ayah', 'path_order',
    ];

    protected function casts(): array
    {
        return [
            'page_number' => 'int',
            'juz_number' => 'int',
            'start_surah_number' => 'int',
            'start_ayah' => 'int',
            'end_surah_number' => 'int',
            'end_ayah' => 'int',
            'path_order' => 'int',
        ];
    }
}
