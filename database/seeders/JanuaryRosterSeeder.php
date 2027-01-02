<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Jadwal shift Januari 2027 (Dinda barista/kasir, Bagas waiters).
 * Hanya mengisi/menimpa shift 1–31 Jan untuk Dinda dan Bagas. Aman dijalankan ulang.
 *
 * php artisan db:seed --class=JanuaryRosterSeeder --force
 */
class JanuaryRosterSeeder extends Seeder
{
    public function run(): void
    {
        $slots = [
            'a' => ['09:00', '22:00'], // shift penuh (*)
            'b' => ['09:00', '17:00'],
            'c' => ['14:00', '22:00'],
            'o' => [null, null],       // OFF
        ];

        // Urutan kode: Dinda, Bagas.
        $rows = [
            '2027-01-01' => 'oa',
            '2027-01-02' => 'bc',
            '2027-01-03' => 'bc',
            '2027-01-04' => 'bc',
            '2027-01-05' => 'bc',
            '2027-01-06' => 'ao',
            '2027-01-07' => 'cb',
            '2027-01-08' => 'bc',
            '2027-01-09' => 'bc',
            '2027-01-10' => 'bc',
            '2027-01-11' => 'oa',
            '2027-01-12' => 'bc',
            '2027-01-13' => 'ao',
            '2027-01-14' => 'cb',
            '2027-01-15' => 'bc',
            '2027-01-16' => 'bc',
            '2027-01-17' => 'bc',
            '2027-01-18' => 'oa',
            '2027-01-19' => 'bc',
            '2027-01-20' => 'ao',
            '2027-01-21' => 'cb',
            '2027-01-22' => 'bc',
            '2027-01-23' => 'bc',
            '2027-01-24' => 'bc',
            '2027-01-25' => 'oa',
            '2027-01-26' => 'bc',
            '2027-01-27' => 'ao',
            '2027-01-28' => 'cb',
            '2027-01-29' => 'bc',
            '2027-01-30' => 'bc',
            '2027-01-31' => 'bc',
        ];

        $crew = array_map(fn (string $name) => $this->employee($name), ['Dinda', 'Bagas']);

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

        $this->command?->info('Jadwal Januari 2027 tersimpan: '.count($rows).' hari × 2 karyawan.');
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
