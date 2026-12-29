<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menggabungkan kriteria "Nyaman dengan anjing" dan "Nyaman dengan kucing"
 * menjadi satu kriteria "Ramah hewan peliharaan" pada database yang sudah berisi data.
 *
 * - Pekerja bernilai "ya" hanya bila sebelumnya "ya" untuk anjing DAN kucing
 *   (pekerja yang alergi salah satu hewan tidak dianggap ramah hewan peliharaan).
 * - Pesanan yang meminta salah satu kriteria lama kini meminta "Ramah hewan peliharaan".
 *
 * Pada database baru (kriteria masih kosong) migrasi ini tidak melakukan apa-apa;
 * KriteriaSeeder langsung membuat kriteria "Ramah hewan peliharaan".
 */
return new class extends Migration
{
    private const ANJING = 'Nyaman dengan anjing';
    private const KUCING = 'Nyaman dengan kucing';
    private const HEWAN = 'Ramah hewan peliharaan';
    private const DESKRIPSI = 'Tidak memiliki fobia atau alergi terhadap hewan peliharaan seperti anjing dan kucing.';

    public function up(): void
    {
        $anjing = DB::table('kriteria')->where('nama_kriteria', self::ANJING)->value('id_kriteria');
        $kucing = DB::table('kriteria')->where('nama_kriteria', self::KUCING)->value('id_kriteria');

        if (! $anjing && ! $kucing) {
            return;
        }

        DB::transaction(function () use ($anjing, $kucing) {
            // Kriteria yang dipertahankan (id terkecil) diganti namanya menjadi "Ramah hewan peliharaan"
            $tujuan = $anjing && $kucing ? min($anjing, $kucing) : ($anjing ?: $kucing);
            $lain = $anjing && $kucing ? max($anjing, $kucing) : null;

            DB::table('kriteria')->where('id_kriteria', $tujuan)->update([
                'nama_kriteria' => self::HEWAN,
                'kategori_kriteria' => 'lingkungan',
                'deskripsi' => self::DESKRIPSI,
            ]);

            if (! $lain) {
                return;
            }

            // Nilai pekerja: "ya" hanya jika "ya" pada kedua kriteria lama
            $idPekerja = DB::table('kriteria_pekerja')->whereIn('id_kriteria', [$tujuan, $lain])
                ->distinct()->pluck('id_pekerja');

            foreach ($idPekerja as $id) {
                $nilai = DB::table('kriteria_pekerja')->where('id_pekerja', $id)
                    ->whereIn('id_kriteria', [$tujuan, $lain])->pluck('nilai_kriteria', 'id_kriteria');

                $ramah = ($nilai[$tujuan] ?? null) === 'ya' && ($nilai[$lain] ?? null) === 'ya';

                DB::table('kriteria_pekerja')->updateOrInsert(
                    ['id_pekerja' => $id, 'id_kriteria' => $tujuan],
                    ['nilai_kriteria' => $ramah ? 'ya' : 'tidak'],
                );
            }

            // Kriteria yang diminta klien: cukup salah satu kriteria lama diminta
            $pesanan = DB::table('kriteria_pemesanan')->where('id_kriteria', $lain)->get();

            foreach ($pesanan as $baris) {
                $sudahAda = DB::table('kriteria_pemesanan')
                    ->where('id_pemesanan', $baris->id_pemesanan)->where('id_kriteria', $tujuan)->exists();

                if (! $sudahAda) {
                    DB::table('kriteria_pemesanan')->insert([
                        'id_pemesanan' => $baris->id_pemesanan,
                        'id_kriteria' => $tujuan,
                        'nilai_yang_diminta' => $baris->nilai_yang_diminta,
                    ]);
                }
            }

            DB::table('kriteria_pemesanan')->where('id_kriteria', $lain)->delete();
            DB::table('kriteria_pekerja')->where('id_kriteria', $lain)->delete();
            DB::table('kriteria')->where('id_kriteria', $lain)->delete();
        });
    }

    public function down(): void
    {
        $hewan = DB::table('kriteria')->where('nama_kriteria', self::HEWAN)->value('id_kriteria');

        if (! $hewan) {
            return;
        }

        DB::transaction(function () use ($hewan) {
            DB::table('kriteria')->where('id_kriteria', $hewan)->update([
                'nama_kriteria' => self::ANJING,
                'deskripsi' => 'Tidak memiliki fobia atau alergi terhadap anjing.',
            ]);

            $kucing = DB::table('kriteria')->insertGetId([
                'nama_kriteria' => self::KUCING,
                'kategori_kriteria' => 'lingkungan',
                'deskripsi' => 'Tidak memiliki fobia atau alergi terhadap kucing.',
            ], 'id_kriteria');

            foreach (DB::table('kriteria_pekerja')->where('id_kriteria', $hewan)->get() as $baris) {
                DB::table('kriteria_pekerja')->insert([
                    'id_pekerja' => $baris->id_pekerja, 'id_kriteria' => $kucing, 'nilai_kriteria' => $baris->nilai_kriteria,
                ]);
            }

            foreach (DB::table('kriteria_pemesanan')->where('id_kriteria', $hewan)->get() as $baris) {
                DB::table('kriteria_pemesanan')->insert([
                    'id_pemesanan' => $baris->id_pemesanan, 'id_kriteria' => $kucing, 'nilai_yang_diminta' => $baris->nilai_yang_diminta,
                ]);
            }
        });
    }
};
