<?php
// Isolated catalog, configuration and generation test: no network or real agent execution.
$fixture = sys_get_temp_dir() . '/davvag-quiz-mapping-' . bin2hex(random_bytes(6));
define('TENANT_RESOURCE_LOCATION', $fixture);
mkdir($fixture . '/data/ai-agent-creator', 0775, true);
class Auth { public static $group='teacher'; public static function Autendicate() { return (object)['group'=>self::$group]; } }
class Profile { public static function getUserProfile() { return (object)['id'=>7,'name'=>'Test teacher']; } }
class SOSSData {
    public static $rows = [];
    public static function WithServiceNamespaces($names, $fn) { return $fn(); }
    public static function Query($ns, $query) {
        $conditions = array_filter(explode(',', $query));
        return (object)['success'=>true,'result'=>array_values(array_filter(self::$rows[$ns]??[],function($row)use($conditions){foreach($conditions as $condition){[$key,$value]=explode(':',$condition,2);if(strval($row->{$key}??'')!==$value)return false;}return true;}))];
    }
    public static function Insert($ns,$item) { $copy=clone $item;$copy->id=count(self::$rows[$ns]??[])+1;self::$rows[$ns][]=$copy;return(object)['success'=>true,'result'=>(object)['generatedId'=>$copy->id]]; }
    public static function Update($ns,$item) { return (object)['success'=>true]; }
}
class DavvagFlow {
    public static $calls=[];
    public static function Execute($app,$flow,$input) {
        self::$calls[]=clone $input;
        return (object)['outData'=>(object)['agentResult'=>(object)['reply'=>json_encode(['title'=>'A test draft','questions'=>[['question_type'=>'multiple_choice','question_text'=>'Which is a producer?','options'=>['Plant','Rock'],'correct_answer'=>'Plant']]])]]];
    }
}
require_once __DIR__.'/../services/api/service.php';
function check($condition,$message) { if(!$condition)throw new RuntimeException($message); }
function callService($method,$body=[]) {
    $req=new class((object)$body) { private $body;function __construct($body){$this->body=$body;}function Body($decode){return $this->body;} };
    $res=new lesson_manager\LessonManagerMemoryResponse();
    return [(new lesson_manager\ApiService())->{$method}($req,$res),$res->GetError()];
}
try {
    $agents=[['agentCode'=>'agent-a','name'=>'First agent','configuration'=>['secret'=>'not-for-settings']],['agentCode'=>'agent-b','name'=>'Mapped quiz agent']];
    file_put_contents($fixture.'/data/ai-agent-creator/agents.json',json_encode($agents));
    SOSSData::$rows=['course_manager_subject'=>[(object)['id'=>5,'course_id'=>4,'teacher_id'=>7]],'lesson_manager_lesson'=>[(object)['id'=>56,'course_id'=>4,'subject_id'=>5,'title'=>'Habitats','description'=>'A habitat connects plants, animals, water and sunlight into an interdependent ecosystem.','status'=>'published']]];
    [$settings,$error]=callService('postGetQuizSettings');
    check(!$error&&!$settings['configured']&&$settings['agentCode']==='','There is no automatic first-agent mapping');
    check(count($settings['agents'])===2&&!isset($settings['agents'][0]['configuration']),'Settings exposes only agent codes and names');
    [, $error]=callService('postGenerateQuiz',['lesson_id'=>56,'agent_code'=>'agent-a']);
    check($error&&count(DavvagFlow::$calls)===0,'An inline agent cannot bypass a missing Settings mapping');
    [, $error]=callService('postSaveQuizSettings',['agentCode'=>'missing']);check(!!$error,'Unknown saved agents cannot be mapped');
    [$saved,$error]=callService('postSaveQuizSettings',['agentCode'=>'agent-b']);check(!$error&&$saved['configured'],'A valid mapping saves');
    [$settings,$error]=callService('postGetQuizSettings');check($settings['agentCode']==='agent-b','Mapping survives a new service instance');
    [$result,$error]=callService('postGenerateQuiz',['lesson_id'=>56,'agent_code'=>'agent-a']);
    check(!$error&&$result['agent_code']==='agent-b'&&DavvagFlow::$calls[0]->agentCode==='agent-b','Generation uses the server mapping and ignores the client agent choice');
    check(count($result['questions'])===1,'The existing generation workflow still saves usable draft questions');
    [, $error]=callService('postSaveQuizSettings',['agentCode'=>['agent-a']]);check(!!$error,'Malformed mappings are rejected');
    [$settings]=callService('postGetQuizSettings');check($settings['agentCode']==='agent-b','Failed saves preserve the previous mapping');
    file_put_contents($fixture.'/data/ai-agent-creator/agents.json',json_encode([$agents[0]]));
    [$config]=callService('postQuizConfiguration');check(!$config['configured'],'Deleted mapped agents are detected');
    [, $error]=callService('postGenerateQuiz',['lesson_id'=>56,'agent_code'=>'agent-a']);check($error&&count(DavvagFlow::$calls)===1,'A deleted mapping cannot fall back to another agent');
    [$saved,$error]=callService('postSaveQuizSettings',['agentCode'=>'']);check(!$error&&!$saved['configured'],'An empty mapping explicitly disables AI generation');
    $hash=hash_file('sha256',$fixture.'/data/lesson-manager/quiz-settings.json');Auth::$group='student';
    [, $error]=callService('postSaveQuizSettings',['agentCode'=>'agent-a']);check(!!$error&&hash_file('sha256',$fixture.'/data/lesson-manager/quiz-settings.json')===$hash,'Students cannot change the mapping');
    [, $error]=callService('postGetQuizSettings');check(!!$error,'Mapping settings require teacher access');
    echo "Quiz agent settings and server mapping tests passed.\n";
} finally {
    foreach (['/data/lesson-manager/quiz-settings.json','/data/lesson-manager/quiz-settings.json.lock','/data/ai-agent-creator/agents.json'] as $file) if(is_file($fixture.$file))unlink($fixture.$file);
    foreach (['/data/lesson-manager','/data/ai-agent-creator','/data',''] as $dir) if(is_dir($fixture.$dir))rmdir($fixture.$dir);
}
