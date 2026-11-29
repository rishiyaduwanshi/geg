<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Section;
use App\Models\Standard;
use App\Models\StandardLink;
use App\Models\StudentAcademic;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Models\Userprofile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SeedDemoSchool extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'school:demo
        {school_id : ID of the school to fill with demo data}
        {--teachers=3 : Number of demo teachers}
        {--students=10 : Number of demo students}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fill one school with demo academic year, class, subjects, teachers and students';

    private const DEMO_SLUG_PREFIX = 'demo';
    private const ACADEMIC_YEAR = '2026-2027';
    private const TEACHER_USERGROUP = 5;
    private const STUDENT_USERGROUP = 6;
    private const SUBJECTS = ['Mathematics', 'English', 'Science', 'Hindi'];
    private const FIRST_NAMES = ['Aarav', 'Ananya', 'Vihaan', 'Diya', 'Kabir', 'Meera', 'Arjun', 'Saanvi', 'Reyansh', 'Kiara'];
    private const LAST_NAMES = ['Sharma', 'Verma', 'Gupta', 'Singh', 'Mehta', 'Patel', 'Reddy', 'Joshi', 'Kumar', 'Das'];

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $school = School::find($this->argument('school_id'));

        if ($school === null) {
            $this->error('School not found.');

            return self::FAILURE;
        }

        if (! Str::startsWith($school->slug, self::DEMO_SLUG_PREFIX)) {
            $this->error("School '{$school->name}' is not a demo school. Demo data can only be added to schools whose slug starts with '".self::DEMO_SLUG_PREFIX."'.");

            return self::FAILURE;
        }

        $teacherCount = max(0, (int) $this->option('teachers'));
        $studentCount = max(0, (int) $this->option('students'));

        if ($teacherCount < 1) {
            $this->error('At least one teacher is needed, because the class must have a class teacher.');

            return self::FAILURE;
        }

        $academicYear = AcademicYear::firstOrCreate(
            ['school_id' => $school->id, 'name' => self::ACADEMIC_YEAR],
            ['start_date' => '2026-04-01', 'end_date' => '2027-03-31', 'status' => 1]
        );

        $alreadySeeded = StandardLink::where('school_id', $school->id)
            ->where('academic_year_id', $academicYear->id)
            ->exists();

        if ($alreadySeeded) {
            $this->error("School {$school->id} already has demo data for ".self::ACADEMIC_YEAR.'. Nothing was changed.');

            return self::FAILURE;
        }

        $password = Str::random(10);
        $emailDomain = Str::slug($school->name).'.demo';

        DB::transaction(function () use ($school, $academicYear, $teacherCount, $studentCount, $password, $emailDomain) {
            $standard = Standard::create([
                'school_id' => $school->id,
                'name'      => 'Class 1',
                'slug'      => 'class-1',
                'order'     => 1,
                'status'    => 1,
            ]);

            $section = Section::create([
                'school_id' => $school->id,
                'name'      => 'A',
                'status'    => 1,
            ]);

            $teacherIds = [];

            for ($i = 1; $i <= $teacherCount; $i++) {
                $first = self::FIRST_NAMES[$i % count(self::FIRST_NAMES)];
                $last = self::LAST_NAMES[$i % count(self::LAST_NAMES)];

                $teacher = $this->createPerson(
                    $school, self::TEACHER_USERGROUP, "teacher{$i}", "teacher{$i}@{$emailDomain}", $first, $last, $password
                );

                TeacherProfile::create([
                    'school_id'        => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'user_id'          => $teacher->id,
                    'designation'      => 'teacher',
                    'employee_id'      => "DEMO-T{$i}",
                    'status'           => 1,
                ]);

                $teacherIds[] = $teacher->id;
            }

            // The class must have a class teacher, which the schema requires.
            $standardLink = StandardLink::create([
                'school_id'        => $school->id,
                'academic_year_id' => $academicYear->id,
                'standard_id'      => $standard->id,
                'section_id'       => $section->id,
                'class_teacher_id' => $teacherIds[0],
                'no_of_students'   => $studentCount,
                'status'           => 1,
            ]);

            foreach (self::SUBJECTS as $subjectName) {
                Subject::create([
                    'school_id'        => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'standard_id'      => $standard->id,
                    'section_id'       => $section->id,
                    'name'             => $subjectName,
                    'code'             => strtoupper(substr($subjectName, 0, 3)),
                    'type'             => 'core',
                    'status'           => 1,
                ]);
            }

            for ($i = 1; $i <= $studentCount; $i++) {
                $first = self::FIRST_NAMES[($i + 3) % count(self::FIRST_NAMES)];
                $last = self::LAST_NAMES[($i + 5) % count(self::LAST_NAMES)];

                $student = $this->createPerson(
                    $school, self::STUDENT_USERGROUP, "student{$i}", "student{$i}@{$emailDomain}", $first, $last, $password
                );

                StudentAcademic::create([
                    'school_id'        => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'user_id'          => $student->id,
                    'standardLink_id'  => $standardLink->id,
                    'roll_number'      => (string) $i,
                ]);
            }
        });

        $this->info("Demo data created for '{$school->name}' ({$academicYear->name}).");
        $this->line("Teachers: {$teacherCount}, Students: {$studentCount}");
        $this->line("Demo login password (shown once): {$password}");
        $this->line("Demo logins look like teacher1@{$emailDomain} and student1@{$emailDomain}");

        return self::SUCCESS;
    }

    /**
     * Create a user with its profile, in the given usergroup.
     *
     * @return \App\Models\User
     */
    private function createPerson(School $school, int $usergroupId, string $name, string $email, string $first, string $last, string $password): User
    {
        $user = User::create([
            'school_id'      => $school->id,
            'usergroup_id'   => $usergroupId,
            'name'           => $name.'-'.$school->id,
            'email'          => $email,
            'mobile_no'      => '9'.str_pad((string) $school->id, 3, '0', STR_PAD_LEFT).str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
            'password'       => Hash::make($password),
            'email_verified' => true,
        ]);

        Userprofile::create([
            'school_id'    => $school->id,
            'user_id'      => $user->id,
            'usergroup_id' => $usergroupId,
            'firstname'    => $first,
            'lastname'     => $last,
            'gender'       => 'male',
            'status'       => 1,
        ]);

        return $user;
    }
}
