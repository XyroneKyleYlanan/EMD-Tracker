<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * Sample departments, until the EMD gives its official list. Running it again
 * adds only what's missing.
 */
class DepartmentSeeder extends Seeder
{
    private const DEPARTMENTS = [
        'COA' => 'College of Accountancy',
        'CAS' => 'College of Arts and Sciences',
        'CBA' => 'College of Business Administration',
        'COC' => 'College of Communication',
        'CED' => 'College of Education',
        'CEA' => 'College of Engineering and Architecture',
        'CICS' => 'College of Informatics and Computing Studies',
        'COL' => 'College of Law',
        'CMT' => 'College of Medical Technology',
        'CON' => 'College of Nursing',
        'CPT' => 'College of Physical Therapy',
        'CRT' => 'College of Respiratory Therapy',
        'IS' => 'Integrated School',
        'SOIR' => 'School of International Relations',
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $short => $name) {
            Department::firstOrCreate(['name' => $name], ['short_name' => $short]);
        }
    }
}
