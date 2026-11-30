<?php
// Reuse the in-memory entitlement fixtures; no tenant database records are changed.
require __DIR__.'/overview_test.php';
Profile::$id=7;
SOSSData::$rows['course_manager_subject'][]=row(['id'=>6,'course_id'=>4,'title'=>'Not enrolled subject','teacher_id'=>7]);
SOSSData::$rows['lesson_manager_lesson'][]=row(['id'=>60,'course_id'=>4,'subject_id'=>6,'lesson_order'=>1,'title'=>'Not enrolled lesson','status'=>'published']);
SOSSData::$rows['lmp_grant'][]=row(['id'=>4,'enrolment_id'=>1,'profile_id'=>7,'lesson_id'=>99,'status'=>'active']);
foreach(SOSSData::$rows['lesson_manager_lesson'] as $lesson){$lesson->is_free='true';$lesson->required_credit_points=0;}
function learningCourse($body){
    $req=new class($body){private $body;function __construct($body){$this->body=(object)$body;}function Body($decode){return $this->body;}};
    $res=new lesson_manager\LessonManagerMemoryResponse();
    $result=(new lesson_manager\ApiService())->postLearningCourse($req,$res);
    return [$result,$res->GetError()];
}
foreach(['web_user','teacher','sysadmin'] as $role){
    Auth::$role=$role;
    [$result,$error]=learningCourse(['course_id'=>4,'learner_only'=>true]);
    check(!$error,'personal learning loads for '.$role);
    $ids=array_map(function($lesson){return $lesson->id;},$result['lessons']);
    check($ids===[56,57,58],'only granted published lessons appear for '.$role);
    $subjects=array_unique(array_map(function($lesson){return $lesson->subject_id;},$result['lessons']));
    check(array_values($subjects)===[5],'unenrolled subjects are absent for '.$role);
    [, $error]=learningCourse(['course_id'=>8,'learner_only'=>true]);
    check(!!$error,'unenrolled course cannot be opened for '.$role);
    [, $error]=learningCourse(['course_id'=>4,'learner_only'=>true,'student_id'=>99]);
    check(!!$error,'personal learner identity cannot be overridden for '.$role);
}
Auth::$role='web_user';
[$result,$error]=learningCourse(['course_id'=>4]);
check(!$error&&count($result['lessons'])===3,'ordinary learner endpoint remains compatible');
echo "Enrolled learning: $checks checks passed.\n";
