<?php
// Isolated authoring test. No application database or real lesson records are used.
define('GROUPID', 'teacher');
class Profile { public static function getUserProfile() { return (object)['id'=>7,'name'=>'Teacher']; } }
class SOSSData {
    public static $rows=[], $writes=[];
    public static function WithServiceNamespaces($ns,$fn) { return $fn(); }
    public static function Query($ns,$query) {
        $parts=array_filter(explode(',',$query));
        return (object)['success'=>true,'result'=>array_values(array_filter(self::$rows[$ns]??[],function($row)use($parts){foreach($parts as $part){[$key,$value]=explode(':',$part,2);if(strval($row->{$key}??'')!==$value)return false;}return true;}))];
    }
    public static function Update($ns,$item) {
        self::$writes[]=[$ns,clone $item];
        foreach(self::$rows[$ns] as &$row)if($row->id===$item->id)$row=clone $item;
        return (object)['success'=>true];
    }
    public static function Insert($ns,$item) {
        $copy=clone $item;$copy->id=100+count(self::$rows[$ns]??[]);self::$rows[$ns][]=$copy;self::$writes[]=[$ns,$copy];
        return (object)['success'=>true,'result'=>(object)['generatedId'=>$copy->id]];
    }
}
require_once __DIR__.'/../services/api/service.php';
function check($value,$message) { if(!$value)throw new RuntimeException($message); }
function seed() {
    SOSSData::$writes=[];
    SOSSData::$rows=[
        'course_manager_subject'=>[(object)['id'=>5,'course_id'=>4,'teacher_id'=>7],(object)['id'=>6,'course_id'=>4,'teacher_id'=>99]],
        'lesson_manager_lesson'=>[(object)['id'=>56,'subject_id'=>5,'course_id'=>4,'status'=>'draft'],(object)['id'=>57,'subject_id'=>6,'course_id'=>4,'status'=>'draft']],
        'course_manager_assignment'=>[(object)['id'=>8,'subject_id'=>5,'title'=>'Original assignment','description'=>'Original instructions','max_mark'=>100,'created_by'=>7,'status'=>'published'],(object)['id'=>9,'subject_id'=>6,'title'=>'Other teacher assignment']],
        'lesson_manager_assignment_rule'=>[(object)['id'=>3,'lesson_id'=>56,'assignment_id'=>8,'status'=>'active'],(object)['id'=>4,'lesson_id'=>57,'assignment_id'=>9,'status'=>'active']]
    ];
}
function save($payload) {
    $req=new class($payload) {private $payload;function __construct($p){$this->payload=$p;}function Body($decode){return $this->payload;}};
    $res=new lesson_manager\LessonManagerMemoryResponse();
    $saved=(new lesson_manager\ApiService())->postSaveAssignmentRule($req,$res);
    return [$saved,$res->GetError()];
}
seed();
$payload=(object)['id'=>3,'lesson_id'=>56,'assignment_id'=>8,'assignment'=>(object)['id'=>99,'subject_id'=>6,'created_by'=>99,'status'=>'deleted','title'=>'Updated assignment','description'=>'Updated instructions','max_mark'=>75]];
[$saved,$error]=save($payload);
check(!$error&&$saved->assignment_id===8,'Existing assignment saves through its lesson editor');
$assignment=SOSSData::$rows['course_manager_assignment'][0];
check($assignment->title==='Updated assignment'&&$assignment->description==='Updated instructions'&&$assignment->max_mark===75,'Editable title, instructions and marking fields are persisted');
check($assignment->id===8&&$assignment->subject_id===5&&$assignment->created_by===7&&$assignment->status==='published','Assignment identity, scope, creator and publication status cannot be replaced by the form');
seed();[$saved,$error]=save((object)['lesson_id'=>56,'assignment'=>(object)['id'=>9,'subject_id'=>6,'title'=>'New assignment','max_mark'=>100]]);
check(!$error&&$saved->assignment_id!==9,'A new assignment cannot overwrite a supplied foreign assignment ID');
check(SOSSData::$rows['course_manager_assignment'][2]->subject_id===5,'New assignment inherits the selected lesson subject');
foreach([
    (object)['id'=>4,'lesson_id'=>56,'assignment_id'=>8,'assignment'=>(object)['title'=>'Hijack']],
    (object)['id'=>3,'lesson_id'=>56,'assignment_id'=>9,'assignment'=>(object)['title'=>'Other subject']],
    (object)['lesson_id'=>57,'assignment_id'=>9,'assignment'=>(object)['title'=>'Outside teaching scope']],
    (object)['lesson_id'=>56,'assignment'=>(object)['title'=>'','max_mark'=>100]],
    (object)['lesson_id'=>56,'assignment'=>(object)['title'=>'Invalid marks','max_mark'=>0]]
]as$invalid){seed();[, $error]=save($invalid);check(!!$error&&count(SOSSData::$writes)===0,'Invalid or out-of-scope edits fail before any assignment writes');}
seed();[$saved,$error]=save((object)['id'=>3,'lesson_id'=>56,'assignment_id'=>8,'passing_mark'=>65]);
check(!$error&&$saved->passing_mark===65,'Existing link-only callers stay compatible');
echo "Studio assignment authoring tests passed.\n";
