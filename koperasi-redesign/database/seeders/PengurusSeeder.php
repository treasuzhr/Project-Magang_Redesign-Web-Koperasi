<?php

namespace Database\Seeders;

use App\Models\Pengurus;
use Illuminate\Database\Seeder;

class PengurusSeeder extends Seeder
{
    private int $nextOrder = 0;

    public function run(): void
    {
        $this->seedPerson(config('organization'), null);
    }

    private function seedPerson(array $person, ?int $parentId): void
    {
        $record = Pengurus::query()->updateOrCreate(
            ['periode' => '2024-2027', 'nama' => $person['name']],
            [
                'jabatan' => $person['position'],
                'kelompok' => str_starts_with($person['position'], 'Pembina')
                    ? 'pembina'
                    : (str_starts_with($person['position'], 'Ka Unit') ? 'unit' : 'pengurus'),
                'foto' => $person['photo'],
                'urutan' => $this->nextOrder++,
                'aktif' => true,
                'atasan_id' => $parentId,
            ],
        );

        foreach ($person['children'] as $child) {
            $this->seedPerson($child, $record->id);
        }
    }
}
