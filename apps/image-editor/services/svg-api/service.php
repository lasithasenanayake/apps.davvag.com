<?php
namespace image_editor;

require_once dirname(__DIR__,2).'/lib/SvgStudioDocument.php';

final class SvgStudioService
{
    private const NS='svg_editor_document';
    private function actor(): int
    {
        if (session_status()===PHP_SESSION_NONE) session_start();
        $user=\Auth::Autendicate();
        if (!$user || empty($user->userid) || strtolower($user->group??'anonymous')==='anonymous') throw new \InvalidArgumentException('Sign in with an active profile to save SVG projects.');
        $stored=\Profile::getUserProfile(); $profile=$stored->profile??$stored;
        if (empty($profile->id) || (int)$profile->id<1) throw new \InvalidArgumentException('An active profile is required.');
        return (int)$profile->id;
    }
    private function run($req,$res,$callback,$write=false)
    {
        try {
            $actor=$this->actor(); $input=$req->Body(true); $input=is_object($input)?get_object_vars($input):(is_array($input)?$input:[]);
            if($write && (!is_string($input['csrf']??null) || empty($_SESSION['svg_editor_csrf']) || !hash_equals($_SESSION['svg_editor_csrf'],$input['csrf']))) throw new \InvalidArgumentException('Your form session expired. Reload the editor and retry.');
            return \SOSSData::WithServiceNamespaces([self::NS],fn()=>$callback($actor,$input));
        } catch(\InvalidArgumentException $e){$res->SetError($e->getMessage());return null;}
        catch(\Throwable $e){error_log('SVG Editor: '.get_class($e));$res->SetError('SVG project storage is unavailable. Your local recovery copy is retained; export a copy and retry.');return null;}
    }
    private function id($id): string {if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('A valid SVG project ID is required.');return $id;}
    private function rows(array $conditions,int $size=1,int $offset=0)
    {
        $reply=\SOSSData::Query(self::NS,['conditions'=>$conditions,'sorting'=>[['column'=>'sysupdated','direction'=>'DESC']],'pageSize'=>$size,'pageFrom'=>$offset]);
        if(empty($reply->success))throw new \RuntimeException('Datastore query failed.');
        return is_array($reply->result??null)?$reply->result:[];
    }
    private function owned(string $id,int $actor)
    {
        $rows=$this->rows([['column'=>'id','value'=>$id],['column'=>'owner_profile_id','value'=>$actor]]);
        if(!$rows)throw new \InvalidArgumentException('The SVG project was not found or is not available to your profile.');
        return $rows[0];
    }
    public function getBootstrap($req,$res){return $this->run($req,$res,function($actor){$_SESSION['svg_editor_csrf']??=bin2hex(random_bytes(32));return ['csrf'=>$_SESSION['svg_editor_csrf'],'profileId'=>$actor,'maxBytes'=>SvgStudioDocument::MAX_BYTES];});}
    public function postList($req,$res){return $this->run($req,$res,function($actor,$in){$page=max(0,min(10000,(int)($in['page']??0)));$rows=$this->rows([['column'=>'owner_profile_id','value'=>$actor]],31,$page*30);$more=count($rows)>30;return ['items'=>array_map(fn($r)=>['id'=>$r->id,'title'=>$r->title,'revision'=>(int)$r->revision,'updated'=>$r->sysupdated??''],array_slice($rows,0,30)),'hasMore'=>$more];});}
    public function postOpen($req,$res){return $this->run($req,$res,function($actor,$in){$row=$this->owned($this->id($in['id']??null),$actor);return ['document'=>['id'=>$row->id,'title'=>$row->title,'revision'=>(int)$row->revision,'source'=>SvgStudioDocument::validate($row->svg_source)]];});}
    public function postSave($req,$res)
    {
        return $this->run($req,$res,function($actor,$in){
            $source=SvgStudioDocument::validate($in['source']??null);
            if(!is_string($in['title']??null))throw new \InvalidArgumentException('A document title is required.');
            $title=trim($in['title']);if($title===''||strlen($title)>640)throw new \InvalidArgumentException('Use a title of 1–160 characters.');
            if(function_exists('mb_strlen')&&mb_strlen($title)>160)throw new \InvalidArgumentException('Use a title of 1–160 characters.');
            if(!isset($in['revision'])||!is_int($in['revision'])||$in['revision']<0)throw new \InvalidArgumentException('A valid base revision is required.');
            $id=$in['id']??'';
            if($id===''){
                if($in['revision']!==0)throw new \InvalidArgumentException('A new project must start at revision zero.');
                $id=bin2hex(random_bytes(16));$revision=1;
                $row=(object)['id'=>$id,'owner_profile_id'=>$actor,'title'=>$title,'revision'=>$revision,'svg_source'=>$source];
                $result=\SOSSData::Insert(self::NS,$row);
                if(empty($result->success))throw new \RuntimeException('Insert failed.');
            }else{
                $id=$this->id($id);$row=$this->owned($id,$actor);
                if((int)$row->revision!==$in['revision'])throw new \InvalidArgumentException('This project changed in another tab. Export your local work before reopening the saved project.');
                $revision=$in['revision']+1;$row->title=$title;$row->svg_source=$source;$row->revision=$revision;
                $result=\SOSSData::UpdateIf(self::NS,$row,['owner_profile_id'=>$actor,'revision'=>$in['revision']]);
                if(empty($result->success))throw new \RuntimeException('Update failed.');
                if(($result->affectedRows??0)!==1)throw new \InvalidArgumentException('Another save won the update. Export your local work before reopening the saved project.');
            }
            return ['id'=>$id,'revision'=>$revision];
        },true);
    }
}
