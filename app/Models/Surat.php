<?php

namespace App\Models;

use App\Support\InputSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Surat extends Model
{
    use HasFactory;

    protected $table = 'surats';

    protected $fillable = [
        'nomor',
        'nama_surat',
        'nama_arab',
        'juz',
        'jumlah_ayat',
        'ket',
    ];

    protected $casts = [
        'nomor' => 'integer',
        'juz' => 'integer',
        'jumlah_ayat' => 'integer',
    ];

    public function getNamaLengkapAttribute(): string
    {
        return $this->nama_arab
            ? "{$this->nomor}. {$this->nama_surat} - {$this->nama_arab}"
            : "{$this->nomor}. {$this->nama_surat}";
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (empty($term)) {
            return $query;
        }

        $rawTerm = trim($term);
        $escapedTerm = InputSanitizer::escapeLike($term);

        return $query->where(function (Builder $q) use ($rawTerm, $escapedTerm) {
            $q->where('nama_surat', 'like', "%{$escapedTerm}%")
              ->orWhere('ket', 'like', "%{$escapedTerm}%");

            if (is_numeric($rawTerm)) {
                $q->orWhere('nomor', (int) $rawTerm)
                  ->orWhere('juz', (int) $rawTerm);
            }
        });
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('nomor');
    }

    public function setoranQurans(): HasMany
    {
        return $this->hasMany(SetoranQuran::class, 'surat_id');
    }

    public function hafalanSurats(): HasMany
    {
        return $this->hasMany(HafalanSurat::class, 'surat_id');
    }

    /**
     * Cek apakah surat sudah dipakai di setoran Quran atau hafalan surat.
     */
    public function isDipakai(): bool
    {
        $usedInSetoran = class_exists(SetoranQuran::class) && $this->setoranQurans()->exists();
        $usedInHafalan = class_exists(HafalanSurat::class) && $this->hafalanSurats()->exists();

        return $usedInSetoran || $usedInHafalan;
    }
}
