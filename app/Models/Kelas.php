<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kelas extends Model
{
    use SoftDeletes;

    protected $table = 'kelas';
    protected $guarded = ['id', 'active_unique_key'];

    protected static function booted(): void
    {
        static::saving(function (Kelas $kelas) {
            unset($kelas->active_unique_key);
        });
    }

    protected function casts(): array
    {
        return [
            'mata_kuliah_id' => 'integer',
            'dosen_id' => 'integer',
            'semester_akademik_id' => 'integer',
            'kapasitas' => 'integer',
        ];
    }

    public function getMulaiAttribute(?string $value): ?string
    {
        return $value !== null ? substr($value, 0, 5) : null;
    }

    public function getSelesaiAttribute(?string $value): ?string
    {
        return $value !== null ? substr($value, 0, 5) : null;
    }

    public function mataKuliah() { return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id'); }
    public function dosen() { return $this->belongsTo(Dosen::class); }
    public function term() { return $this->belongsTo(SemesterAkademik::class, 'semester_akademik_id'); }
    public function enrollments() { return $this->hasMany(KrsDetail::class, 'kelas_id'); }
    public function peserta() { return $this->hasMany(KrsDetail::class, 'kelas_id')->whereHas('krs', fn ($q) => $q->where('status', 'approved')); }
}