<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Jadwal shift Desember 2026 dari "Jadwal Shift Xiway Coffee Cimahi — Desember 2026 (1).xlsx" (revisi).
 * Hanya mengisi/menimpa shift 1–31 Des untuk Dinda, Jimmy, Bagas. Aman dijalankan ulang.
 *
 * php artisan db:seed --class=DecemberRosterSeeder --force
 */
class DecemberRosterSeeder extends Seeder
{
    public function run(): void
    {
        $slots = [
            'a' => ['09:00', '22:00'], // shift penuh (rekan barista OFF)
            'b' => ['09:00', '17:00'],
            'c' => ['14:00', '22:00'],
            'o' => [null, null],       // OFF
        ];

        // Urutan kode: Dinda, Jimmy, Bagas.
        $rows = [
            '2026-12-01' => 'oac',
            '2026-12-02' => 'aoc',
            '2026-12-03' => 'cbo',
            '2026-12-04' => 'bcc',
            '2026-12-05' => 'bcc',
            '2026-12-06' => 'cbc',
            '2026-12-07' => 'cbc',
            '2026-12-08' => 'oac',
            '2026-12-09' => 'bco',
            '2026-12-10' => 'aoc',
            '2026-12-11' => 'cbc',
            '2026-12-12' => 'bcc',
            '2026-12-13' => 'bcc',
            '2026-12-14' => 'cbc',
            '2026-12-15' => 'cbo',
            '2026-12-16' => 'oac',
            '2026-12-17' => 'aoc',
            '2026-12-18' => 'cbc',
            '2026-12-19' => 'cbc',
            '2026-12-20' => 'bcc',
            '2026-12-21' => 'aoc',
            '2026-12-22' => 'cbo',
            '2026-12-23' => 'oac',
            '2026-12-24' => 'bcc', // Malam Natal, semua masuk
            '2026-12-25' => 'bcc', // Hari Natal, semua masuk
            '2026-12-26' => 'cbc', // Libur akhir tahun, semua masuk
            '2026-12-27' => 'cbc',
            '2026-12-28' => 'bcc',
            '2026-12-29' => 'bcc',
            '2026-12-30' => 'cbc',
            '2026-12-31' => 'cbc', // Malam Tahun Baru, semua masuk
        ];

        $crew = array_map(fn (string $name) => $this->employee($name), ['Dinda', 'Jimmy', 'Bagas']);

        DB::transaction(function () use ($rows, $crew, $slots) {
            foreach ($rows as $date => $code) {
                foreach ($crew as $index => $employee) {
                    [$start, $end] = $slots[$code[$index]];
                    $shift = $employee->shifts()->whereDate('work_date', $date)->first()
                        ?? $employee->shifts()->make(['work_date' => $date]);
                    $shift->fill(['starts_at' => $start, 'ends_at' => $end])->save();
                }
            }
        });

        $this->command?->info('Jadwal Desember 2026 tersimpan: '.count($rows).' hari × 3 karyawan.');
    }

    protected function employee(string $name): Employee
    {
        return Employee::query()
            ->where('is_active', true)
            ->whereHas('user', fn ($q) => $q->where('name', $name))
            ->first()
            ?? throw new RuntimeException("Karyawan aktif \"{$name}\" tidak ditemukan. Jalankan NovemberRosterSeeder dulu.");
    }
}
