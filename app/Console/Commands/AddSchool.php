<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AddSchool extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'school:add
        {name : School name}
        {email : School email}
        {phone : School phone number}
        {admin_email : Login email for the school admin}
        {admin_mobile : Mobile number of the school admin}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a school together with its SchoolAdmin account';

    /**
     * Minimum length for the school admin password.
     */
    private const MIN_PASSWORD_LENGTH = 8;

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $input = [
            'name'         => $this->argument('name'),
            'email'        => $this->argument('email'),
            'phone'        => $this->argument('phone'),
            'admin_email'  => $this->argument('admin_email'),
            'admin_mobile' => $this->argument('admin_mobile'),
        ];

        $validator = Validator::make($input, [
            'name'         => ['required', 'string', 'max:255', 'unique:schools,name'],
            'email'        => ['required', 'email', 'max:255', 'unique:schools,email'],
            'phone'        => ['required', 'string', 'max:20', 'unique:schools,phone'],
            'admin_email'  => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_mobile' => ['required', 'string', 'max:20'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $slug = Str::slug($input['name']);
        $adminName = $slug.'-admin';

        if (User::where('name', $adminName)->exists()) {
            $this->error("A user named '{$adminName}' already exists. Choose a different school name.");

            return self::FAILURE;
        }

        $password = $this->resolveAdminPassword();

        if ($password === null) {
            return self::FAILURE;
        }

        $school = DB::transaction(function () use ($input, $slug, $adminName, $password) {
            $school = School::create([
                'name'   => $input['name'],
                'email'  => $input['email'],
                'phone'  => $input['phone'],
                'slug'   => $slug,
                'status' => 1,
            ]);

            User::create([
                'school_id'      => $school->id,
                'usergroup_id'   => User::SCHOOLADMIN_USERGROUP_ID,
                'name'           => $adminName,
                'email'          => $input['admin_email'],
                'mobile_no'      => $input['admin_mobile'],
                'password'       => Hash::make($password),
                'email_verified' => true,
            ]);

            return $school;
        });

        $this->info("School '{$school->name}' created with id {$school->id}.");
        $this->line("SchoolAdmin login: {$input['admin_email']}");

        return self::SUCCESS;
    }

    /**
     * Use SCHOOL_ADMIN_PASSWORD when it is set, so the command works in shells
     * where hidden prompts do not accept input. Otherwise ask for the password
     * twice. Returns null when the password is not acceptable.
     *
     * @return string|null
     */
    private function resolveAdminPassword(): ?string
    {
        $fromEnvironment = getenv('SCHOOL_ADMIN_PASSWORD');

        if ($fromEnvironment !== false && $fromEnvironment !== '') {
            $password = $fromEnvironment;
        } else {
            $password = (string) $this->secret('Admin password (min '.self::MIN_PASSWORD_LENGTH.' characters)');

            if ($password !== (string) $this->secret('Confirm admin password')) {
                $this->error('Passwords do not match.');

                return null;
            }
        }

        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->error('Password must be at least '.self::MIN_PASSWORD_LENGTH.' characters.');

            return null;
        }

        return $password;
    }
}
