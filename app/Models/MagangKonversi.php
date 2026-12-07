<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MagangKonversi extends Model
{
    protected $table = 'magang_konversi';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mata_kuliah_id' => 'integer',
            'sks_diakui' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function mataKuliah()
    {
        return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id');
    }
}
