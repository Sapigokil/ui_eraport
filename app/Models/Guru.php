<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Guru extends Model
{
    use HasFactory;

    protected $table = 'guru';
    protected $primaryKey = 'id_guru';
    public $timestamps = false;

    protected $fillable = [
        'nama_guru',
        'nip',
        'nuptk',
        'jenis_kelamin',
        'jenis_ptk',
        'role',
        'status',
    ];

    /**
     * Model lifecycle events: otomatis sinkronkan nama_guru ke tabel users (name)
     * dan tabel kelas (wali_kelas) setiap kali atribut nama_guru berubah melalui Eloquent.
     */
    protected static function booted(): void
    {
        static::updated(function (Guru $guru) {
            if ($guru->wasChanged('nama_guru')) {
                $namaBaru = trim((string) $guru->nama_guru);

                if ($namaBaru !== '') {
                    User::where('id_guru', $guru->id_guru)
                        ->where('name', '!=', $namaBaru)
                        ->update(['name' => $namaBaru]);

                    Kelas::where('id_guru', $guru->id_guru)
                        ->where(function ($q) use ($namaBaru) {
                            $q->whereNull('wali_kelas')
                              ->orWhere('wali_kelas', '!=', $namaBaru);
                        })
                        ->update(['wali_kelas' => $namaBaru]);
                }
            }
        });
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id_guru', 'id_guru');
    }

    public function detailGuru()
    {
        return $this->hasOne(DetailGuru::class, 'id_guru', 'id_guru');
    }

    public function pembelajaran()
    {
        return $this->hasMany(Pembelajaran::class, 'id_guru', 'id_guru');
    }

    /**
     * Relasi ke tabel ekskul (One to Many)
     */
    public function ekskul()
    {
        return $this->hasMany(Ekskul::class, 'id_guru', 'id_guru');
    }

    /**
     * Accessor untuk format nama (opsional)
     */
    public function getNamaGuruUpperAttribute()
    {
        return strtoupper($this->nama_guru);
    }

    /**
     * Scope untuk filter guru aktif
     */
    public function scopeAktif($query)
    {
        return $query->where('status', 'aktif');
    }

    public function kelasBinaan()
    {
        return $this->hasOne(Kelas::class, 'id_guru', 'id_guru');
    }
}