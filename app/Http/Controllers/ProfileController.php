<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use App\Models\Guru;
use App\Models\DetailGuru;

class ProfileController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $guru = null;
        $detail = null;

        if (!empty($user->id_guru)) {
            $guru = Guru::with('detailGuru')->find($user->id_guru);
            $detail = $guru ? $guru->detailGuru : null;
        }

        return view('laravel-examples.user-profile', compact('user', 'guru', 'detail'));
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        $isGuru = !empty($user->id_guru);

        if ($isGuru) {
            $guru = Guru::with('detailGuru')->findOrFail($user->id_guru);
            $detailId = $guru->detailGuru->id_detail ?? null;

            $request->validate([
                // Akun & Identitas Utama Guru
                'nama_guru'             => 'required|string|max:255',
                'jenis_kelamin'         => 'required|in:Laki-laki,Perempuan,L,P',
                'email'                 => [
                    'required',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($user->id),
                    Rule::unique('detail_guru', 'email')->ignore($detailId, 'id_detail'),
                ],
                'password'              => 'nullable|string|min:6|confirmed',

                // Biodata Pribadi
                'tempat_lahir'          => 'nullable|string|max:100',
                'tanggal_lahir'         => 'nullable|date',
                'agama'                 => 'nullable|string|max:50',
                'kewarganegaraan'       => 'nullable|string|max:50',

                // Kontak & Domisili
                'no_hp'                 => 'nullable|string|max:20',
                'no_telp'               => 'nullable|string|max:20',
                'alamat'                => 'nullable|string|max:255',
                'rt'                    => 'nullable|string|max:10',
                'rw'                    => 'nullable|string|max:10',
                'dusun'                 => 'nullable|string|max:100',
                'kelurahan'             => 'nullable|string|max:100',
                'kecamatan'             => 'nullable|string|max:100',
                'kode_pos'              => 'nullable|string|max:10',
                'lintang'               => 'nullable|string|max:50',
                'bujur'                 => 'nullable|string|max:50',

                // Kependudukan & Keluarga
                'nik'                   => [
                    'nullable',
                    'string',
                    'max:20',
                    Rule::unique('detail_guru', 'nik')->ignore($detailId, 'id_detail'),
                ],
                'no_kk'                 => 'nullable|string|max:20',
                'status_perkawinan'     => 'nullable|string|max:50',
                'nama_suami_istri'      => 'nullable|string|max:150',
                'nip_suami_istri'       => 'nullable|string|max:30',
                'pekerjaan_suami_istri' => 'nullable|string|max:100',

                // Keuangan & Pajak
                'npwp'                  => 'nullable|string|max:30',
                'nama_wajib_pajak'      => 'nullable|string|max:150',
                'bank'                  => 'nullable|string|max:100',
                'norek_bank'            => 'nullable|string|max:50',
                'nama_rek'              => 'nullable|string|max:150',

                // Kompetensi Khusus
                'keahlian_braille'      => 'nullable|boolean',
                'keahlian_isyarat'      => 'nullable|boolean',
            ], [
                'nama_guru.required' => 'Nama lengkap beserta gelar wajib diisi.',
                'email.required'     => 'Alamat email wajib diisi.',
                'email.unique'       => 'Alamat email sudah digunakan oleh akun lain.',
                'nik.unique'         => 'NIK sudah terdaftar pada data guru lain.',
                'password.min'       => 'Password baru minimal terdiri dari 6 karakter.',
                'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            ]);

            DB::beginTransaction();
            try {
                // 1. Update Tabel Guru (Hanya field yang diizinkan diubah)
                $guru->update([
                    'nama_guru'     => trim($request->nama_guru),
                    'jenis_kelamin' => $request->jenis_kelamin,
                ]);

                // 2. Update/Create Tabel DetailGuru (Tanpa nama_ibu_kandung & field kepegawaian dikunci)
                $detailData = $request->only([
                    'tempat_lahir',
                    'tanggal_lahir',
                    'agama',
                    'kewarganegaraan',
                    'no_hp',
                    'no_telp',
                    'email',
                    'alamat',
                    'rt',
                    'rw',
                    'dusun',
                    'kelurahan',
                    'kecamatan',
                    'kode_pos',
                    'lintang',
                    'bujur',
                    'nik',
                    'no_kk',
                    'status_perkawinan',
                    'nama_suami_istri',
                    'nip_suami_istri',
                    'pekerjaan_suami_istri',
                    'npwp',
                    'nama_wajib_pajak',
                    'bank',
                    'norek_bank',
                    'nama_rek',
                ]);

                $detailData['keahlian_braille'] = $request->has('keahlian_braille') ? 1 : 0;
                $detailData['keahlian_isyarat'] = $request->has('keahlian_isyarat') ? 1 : 0;

                DetailGuru::updateOrCreate(
                    ['id_guru' => $guru->id_guru],
                    $detailData
                );

                // 3. Sinkronisasi Akun Login (Tabel Users)
                $userData = [
                    'name'  => trim($request->nama_guru),
                    'email' => trim($request->email),
                ];

                if (!empty($request->no_hp)) {
                    $userData['phone'] = trim($request->no_hp);
                }

                if ($request->filled('password')) {
                    $userData['password'] = Hash::make($request->password);
                }

                $user->update($userData);

                DB::commit();
                return back()->with('success', 'Profil dan biodata guru berhasil diperbarui.');
            } catch (\Exception $e) {
                DB::rollBack();
                return back()->withInput()->with('error', 'Gagal memperbarui profil: ' . $e->getMessage());
            }
        }

        // Fallback untuk pengguna non-guru (Admin / Siswa)
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:6|confirmed',
        ]);

        $userData = [
            'name'  => trim($request->name),
            'email' => trim($request->email),
        ];

        if ($request->filled('password')) {
            $userData['password'] = Hash::make($request->password);
        }

        $user->update($userData);

        return back()->with('success', 'Profil pengguna berhasil diperbarui.');
    }
}