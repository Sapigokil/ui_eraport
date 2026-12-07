<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DetailGuru extends Model
{
    use HasFactory;

    protected $table = 'detail_guru';
    protected $primaryKey = 'id_detail';
    public $timestamps = false;

    protected $fillable = [
        'id_guru',
        'id_pembelajaran',
        'tempat_lahir',
        'tanggal_lahir',
        'status_kepegawaian',
        'agama',
        'alamat',
        'rt',
        'rw',
        'dusun',
        'kelurahan',
        'kecamatan',
        'kode_pos',
        'no_telp',
        'no_hp',
        'email',
        'tugas_tambahan',
        'sk_cpns',
        'tgl_cpns',
        'sk_pengangkatan',
        'tmt_pengangkatan',
        'lembaga_pengangkatan',
        'pangkat_gol',
        'sumber_gaji',
        'nama_ibu_kandung',
        'status_perkawinan',
        'nama_suami_istri',
        'nip_suami_istri',
        'pekerjaan_suami_istri',
        'tmt_pns',
        'lisensi_kepsek',
        'diklat_kepengawasan',
        'keahlian_braille',
        'keahlian_isyarat',
        'npwp',
        'nama_wajib_pajak',
        'kewarganegaraan',
        'bank',
        'norek_bank',
        'nama_rek',
        'nik',
        'no_kk',
        'karpeg',
        'karis_karsu',
        'lintang',
        'bujur',
        'nuks'
    ];

    /**
     * Model lifecycle events: otomatis sinkronkan email & no_hp dari detail_guru
     * ke tabel users setiap kali data disimpan (created/updated).
     */
    protected static function booted(): void
    {
        static::saved(function (DetailGuru $detail) {
            if (empty($detail->id_guru)) {
                return;
            }

            if (!$detail->wasRecentlyCreated && !$detail->wasChanged(['email', 'no_hp'])) {
                return;
            }

            $user = User::where('id_guru', $detail->id_guru)->first();
            if (!$user) {
                return;
            }

            $userUpdates = [];

            if ($detail->wasRecentlyCreated || $detail->wasChanged('email')) {
                $emailBaru = trim((string) $detail->email);
                if ($emailBaru !== '' && $emailBaru !== $user->email) {
                    $emailDipakaiUserLain = User::where('email', $emailBaru)
                        ->where('id', '!=', $user->id)
                        ->exists();

                    if (!$emailDipakaiUserLain) {
                        $userUpdates['email'] = $emailBaru;
                    }
                }
            }

            if ($detail->wasRecentlyCreated || $detail->wasChanged('no_hp')) {
                $hpBaru = trim((string) $detail->no_hp);
                if ($hpBaru !== '' && $hpBaru !== ($user->phone ?? '')) {
                    $userUpdates['phone'] = $hpBaru;
                }
            }

            if (!empty($userUpdates)) {
                $user->update($userUpdates);
            }
        });
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'id_guru', 'id_guru');
    }
}