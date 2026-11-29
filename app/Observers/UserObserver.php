<?php

namespace App\Observers;

use Illuminate\Support\Facades\Cache;
use App\Helpers\SiteHelper;
use App\Models\User;

class UserObserver
{
    /**
     * Handle the user "created" event.
     *
     * @param  \App\Models\User  $user
     * @return void
     */
    public function created(User $user)
    {
        $this->forgetCaches($user);
    }

    /**
     * Handle the user "updated" event.
     *
     * @param  \App\Models\User  $user
     * @return void
     */
    public function updated(User $user)
    {
        $this->forgetCaches($user);
    }

    /**
     * Clear school-level caches, plus class caches when the user is a student.
     * Non-student users (admins, teachers) have no academic record, so the
     * class-level keys are skipped for them.
     *
     * @param  \App\Models\User  $user
     * @return void
     */
    private function forgetCaches(User $user): void
    {
        Cache::forget('parent_list'.$user->school_id);
        Cache::forget('standardLink'.$user->school_id);

        $standardLinkId = $user->studentAcademicLatest?->standardLink_id;

        if ($standardLinkId === null) {
            return;
        }

        Cache::forget('class_students_'.$standardLinkId);
        Cache::forget('class_student_count'.$standardLinkId);
    }

    /**
     * Handle the user "deleted" event.
     *
     * @param  \App\Models\User  $user
     * @return void
     */
    public function deleted(User $user)
    {
        //
    }

    /**
     * Handle the user "restored" event.
     *
     * @param  \App\Models\User  $user
     * @return void
     */
    public function restored(User $user)
    {
        //
    }

    /**
     * Handle the standard link "force deleted" event.
     *
     * @param  \App\Models\User  $user
     * @return void
     */
    public function forceDeleted(User $user)
    {
        //
    }
}