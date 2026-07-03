<?php

declare(strict_types=1);

namespace App\Support;

final class ClassDefaults
{
    /** @return list<array{code: string, name: string, sort_order: int, public_list_mode: string}> */
    public static function standardSet(): array
    {
        return [
            ['code' => 'apen_junior', 'name' => 'Åpen junior', 'sort_order' => 1, 'public_list_mode' => 'roster'],
            ['code' => 'apen_voksen', 'name' => 'Åpen voksen', 'sort_order' => 2, 'public_list_mode' => 'roster'],
            ['code' => 'sta', 'name' => 'STÅ', 'sort_order' => 3, 'public_list_mode' => 'scoring'],
            ['code' => 'sittende', 'name' => 'SITTENDE', 'sort_order' => 4, 'public_list_mode' => 'scoring'],
        ];
    }
}
