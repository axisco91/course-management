<?php

namespace App\Console\Commands;

use App\Helpers\CourseStatusHelper;
use App\Models\Course;
use App\Models\CourseStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class updateCoursesStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'updateCoursesStatus';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command to update course status';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $anulado = CourseStatus::where('name', 'ANULADO')->first();
        $courses = Course::all();

        foreach ($courses as $course) {
            if ($anulado && (int) $course->course_status_id === (int) $anulado->id) {
                continue;
            }

            if (empty($course->beginning) || empty($course->end)) {
                continue;
            }

            $course_status_id = CourseStatusHelper::updateCourseStatus($course->beginning, $course->end);

            if ($course_status_id && (int) $course->course_status_id !== (int) $course_status_id) {
                $course->update([
                    'course_status_id' => $course_status_id
                ]);
            }
        }

        return 0;
    }
}
